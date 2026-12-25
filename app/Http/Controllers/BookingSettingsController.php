<?php

namespace App\Http\Controllers;

use App\Actions\Booking\StaffTimeOff;
use App\Models\BookingService;
use App\Models\BookingStaff;
use App\Models\Delivery;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\DeskCalendar;
use App\Support\Scheduler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookingSettingsController extends Controller
{
    public function __construct(private CurrentWorkspace $current) {}

    public function index(Request $request)
    {
        $workspace = $this->current->workspace;
        $canManage = Gate::allows('update', $workspace);
        $staffQuery = BookingStaff::query()->where('workspace_id', $workspace->id)->active();
        $staffList = (clone $staffQuery)
            ->when(! $canManage, fn ($query) => $query->where('user_id', $request->user()->id))
            ->with([
                'user',
                'closures' => fn ($query) => $query->where('local_date', '>=', now()->subDay()->toDateString())->orderBy('local_date'),
                'timeBlocks' => fn ($query) => $query->where('ends_at', '>', now()->timestamp)->orderBy('starts_at'),
            ])->get();
        $services = BookingService::query()->where('workspace_id', $workspace->id)->orderBy('name')->get();
        $availableMembers = $canManage ? $workspace->memberships()->active()->whereNotIn('user_id', $staffQuery->select('user_id'))
            ->with('user')->get() : collect();

        $input = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'view' => ['nullable', 'in:day,week'],
            'staff' => ['nullable', 'integer', Rule::in($staffList->modelKeys())],
        ]);
        $date = $input['date'] ?? now($workspace->timezone)->toDateString();
        $calendarView = $input['view'] ?? 'week';
        $filterStaff = isset($input['staff']) ? (int) $input['staff'] : null;
        $calendar = DeskCalendar::build($workspace, $request->user(), $date, $calendarView, $filterStaff);
        $cron = Scheduler::isRunning();
        $pendingMail = Gate::allows('retryDelivery', $workspace)
            ? $workspace->deliveries()->where('kind', 'booking')->whereIn('state', [Delivery::PENDING, Delivery::FAILED])
                ->latest('id')->limit(20)->get(['id', 'recipient', 'tries', 'last_error_code'])
            : collect();

        return view('booking.dashboard', compact('workspace', 'staffList', 'services', 'availableMembers', 'canManage', 'calendar', 'calendarView', 'cron', 'date', 'filterStaff', 'pendingMail'));
    }

    public function createStaff(Request $request)
    {
        $workspace = $this->managedWorkspace();
        $input = $request->validate(['user_id' => ['required', 'integer'], 'timezone' => ['required', 'timezone:all']]);
        abort_unless($workspace->memberships()->active()->where('user_id', $input['user_id'])->exists(), 404);
        BookingStaff::query()->where('workspace_id', $workspace->id)->firstOrCreate(
            ['workspace_id' => $workspace->id, 'user_id' => $input['user_id']],
            ['timezone' => $input['timezone'], 'weekly_hours' => []],
        );

        return $this->backToDashboard('Staff profile created.');
    }

    public function createService(Request $request)
    {
        $workspace = $this->managedWorkspace();
        $data = $request->validate($this->serviceRules() + [
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                Rule::unique('booking_services')->where('workspace_id', $workspace->id)],
        ]);
        $staff = $this->eligibleStaffIds($workspace, $data['staff']);
        unset($data['staff']);

        DB::transaction(function () use ($workspace, $data, $staff) {
            $service = new BookingService($data);
            $service->workspace()->associate($workspace)->save();
            $service->staff()->sync($staff);
        }, 3);

        return $this->backToDashboard('Service published.');
    }

    public function editService(int $service)
    {
        $workspace = $this->managedWorkspace();
        $editingService = BookingService::query()->where('workspace_id', $workspace->id)->findOrFail($service);
        $staffList = BookingStaff::query()->where('workspace_id', $workspace->id)->active()->with('user')->get();
        $selectedStaff = $editingService->staff()->pluck('booking_staff.id')->all();

        return view('booking.edit-service', compact('workspace', 'editingService', 'staffList', 'selectedStaff'));
    }

    public function updateService(Request $request, int $service)
    {
        $workspace = $this->managedWorkspace();
        BookingService::query()->where('workspace_id', $workspace->id)->findOrFail($service);
        $data = $request->validate($this->serviceRules() + ['terms_revision' => ['required', 'integer', 'min:1']]);
        $staff = $this->eligibleStaffIds($workspace, $data['staff']);

        DB::transaction(function () use ($workspace, $service, $data, $staff) {
            // Match the appointment write order. Foreign keys also lock staff when attaching them.
            foreach ($staff as $id) {
                BookingStaff::lockSchedule($workspace->id, $id);
            }

            $record = BookingService::query()->where('workspace_id', $workspace->id)->lockForUpdate()->findOrFail($service);
            abort_unless($record->terms_revision === (int) $data['terms_revision'], 409, 'This service changed while you were editing. Reopen it to see the latest settings.');
            unset($data['staff'], $data['terms_revision']);

            $record->fill($data);
            $record->terms_revision++;
            $record->save();
            $record->staff()->sync($staff);
        }, 3);

        return $this->backToDashboard('Service updated. Existing appointments keep their booked terms.');
    }

    public function serviceVisibility(Request $request, int $service)
    {
        $workspace = $this->managedWorkspace();
        $data = $request->validate(['active' => ['required', 'boolean']]);
        $record = BookingService::query()->where('workspace_id', $workspace->id)->findOrFail($service);
        BookingService::query()->whereKey($record->id)->where('active', '!=', (bool) $data['active'])
            ->increment('terms_revision', 1, ['active' => (bool) $data['active']]);

        return $this->backToDashboard('Service visibility updated.');
    }

    private function serviceRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'duration' => ['required', 'integer', 'between:15,240', 'multiple_of:15'],
            'buffer_before' => ['required', 'integer', 'between:0,120'],
            'buffer_after' => ['required', 'integer', 'between:0,120'],
            'notice_hours' => ['required', 'integer', 'between:0,168'],
            'cutoff_hours' => ['required', 'integer', 'between:0,168'],
            'horizon_days' => ['required', 'integer', 'between:7,90'],
            'staff' => ['required', 'array', 'list', 'max:50'],
            'staff.*' => ['required', 'integer', 'distinct'],
        ];
    }

    private function eligibleStaffIds(Workspace $workspace, array $ids): array
    {
        $active = BookingStaff::query()->whereIn('id', $ids)->where('workspace_id', $workspace->id)->active()->orderBy('id')->pluck('id')->all();
        abort_unless(count($active) === count($ids), 404);

        return $active;
    }

    public function availability(Request $request, int $staff)
    {
        $raw = $request->input('hours');
        if (is_array($raw)) {
            foreach ($raw as $day => $windows) {
                if (is_array($windows) && (array_key_exists('start', $windows) || array_key_exists('end', $windows))) {
                    $raw[$day] = [$windows];
                }
            }
            $request->merge(['hours' => $raw]);
        }
        $data = $request->validate([
            'hours' => ['required', 'array:1,2,3,4,5,6,7'],
            'hours.*' => ['array', 'list', 'max:3'],
            'hours.*.*' => ['array:start,end'],
            'hours.*.*.start' => ['nullable', 'date_format:H:i'],
            'hours.*.*.end' => ['nullable', 'date_format:H:i'],
        ]);

        $hours = [];
        foreach ($data['hours'] as $day => $windows) {
            $intervals = [];
            foreach ($windows as $interval) {
                $start = $interval['start'] ?? null;
                $end = $interval['end'] ?? null;
                if ($start === null && $end === null) {
                    continue;
                }
                if ($start === null || $end === null || $start >= $end) {
                    throw ValidationException::withMessages(['hours' => 'Enter an opening and a later closing time for each interval.']);
                }
                $intervals[] = compact('start', 'end');
            }
            usort($intervals, fn (array $first, array $second) => $first['start'] <=> $second['start']);
            $hours[$day] = $this->combineAdjacentHours($intervals);
        }

        DB::transaction(fn () => $this->lockedStaff($request, $staff)->update(['weekly_hours' => $hours]), 3);

        return $this->backToDashboard('Weekly hours saved. Confirmed appointments keep their times.');
    }

    private function combineAdjacentHours(array $intervals): array
    {
        $hours = [];
        foreach ($intervals as $current) {
            $previous = array_key_last($hours);
            if ($previous !== null && $current['start'] < $hours[$previous]['end']) {
                throw ValidationException::withMessages(['hours' => 'Working intervals on the same day must not overlap.']);
            }
            if ($previous !== null && $current['start'] === $hours[$previous]['end']) {
                $hours[$previous]['end'] = $current['end'];
            } else {
                $hours[] = $current;
            }
        }

        return $hours;
    }

    public function closeDate(Request $request, StaffTimeOff $timeOff, int $staff)
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        DB::transaction(fn () => $timeOff->closeDate($this->lockedStaff($request, $staff), $data['date']), 3);

        return $this->backToDashboard('Date closed.');
    }

    public function openDate(Request $request, int $staff, int $closure)
    {
        DB::transaction(fn () => $this->lockedStaff($request, $staff)->closures()->findOrFail($closure)->delete(), 3);

        return $this->backToDashboard('Closure removed.');
    }

    public function blockTime(Request $request, StaffTimeOff $timeOff, int $staff)
    {
        $data = $request->validate([
            'block_date' => ['required', 'date_format:Y-m-d'],
            'block_start' => ['required', 'date_format:H:i'],
            'block_end' => ['required', 'date_format:H:i', 'after:block_start'],
        ]);
        DB::transaction(fn () => $timeOff->blockTime(
            $this->lockedStaff($request, $staff), $data['block_date'], $data['block_start'], $data['block_end']
        ), 3);

        return $this->backToDashboard('Time blocked.');
    }

    public function unblockTime(Request $request, int $staff, int $block)
    {
        DB::transaction(fn () => $this->lockedStaff($request, $staff)->timeBlocks()->findOrFail($block)->delete(), 3);

        return $this->backToDashboard('Time block removed.');
    }

    private function lockedStaff(Request $request, int $staff): BookingStaff
    {
        $workspace = $this->current->workspace;
        $profile = BookingStaff::lockSchedule($workspace->id, $staff);
        abort_unless($profile->user_id === $request->user()->id || Gate::allows('update', $workspace), 403);

        return $profile;
    }

    private function managedWorkspace(): Workspace
    {
        $workspace = $this->current->workspace;
        Gate::authorize('update', $workspace);

        return $workspace;
    }

    private function backToDashboard(string $message)
    {
        return redirect()->route('bookslot.dashboard', $this->current->workspace->slug, 303)->with('status', $message);
    }
}
