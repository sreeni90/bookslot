<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingService;
use App\Models\BookingStaff;
use App\Models\Delivery;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\Scheduler;
use Carbon\CarbonImmutable;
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
            ->with(['user', 'closures' => fn ($query) => $query->where('local_date', '>=', now()->subDay()->toDateString())->orderBy('local_date')])->get();
        $services = BookingService::query()->where('workspace_id', $workspace->id)->orderBy('name')->get();
        $availableMembers = $canManage ? $workspace->memberships()->active()->whereNotIn('user_id', $staffQuery->select('user_id'))
            ->with('user')->get() : collect();

        $input = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'staff' => ['nullable', 'integer', Rule::in($staffList->modelKeys())],
        ]);
        $date = $input['date'] ?? null;
        $filterStaff = isset($input['staff']) ? (int) $input['staff'] : null;
        $appointments = Booking::query()->where('workspace_id', $workspace->id)->with(['service', 'staff.user'])
            ->when(! $canManage, fn ($query) => $query->whereIn('booking_staff_id', $staffList->modelKeys()))
            ->when($filterStaff, fn ($query) => $query->where('booking_staff_id', $filterStaff))
            ->when($date, function ($query, $date) use ($workspace) {
                $day = CarbonImmutable::parse($date, $workspace->timezone)->startOfDay();

                return $query->where('starts_at', '>=', $day->timestamp)->where('starts_at', '<', $day->addDay()->startOfDay()->timestamp);
            }, fn ($query) => $query->where('starts_at', '>=', now()->startOfDay()->timestamp))
            ->orderBy('starts_at')->paginate(20)->withQueryString();
        $cron = Scheduler::isRunning();
        $pendingMail = Gate::allows('retryDelivery', $workspace)
            ? $workspace->deliveries()->where('kind', 'booking')->whereIn('state', [Delivery::PENDING, Delivery::FAILED])
                ->latest('id')->limit(20)->get(['id', 'recipient', 'tries', 'last_error_code'])
            : collect();

        return view('booking.dashboard', compact('workspace', 'staffList', 'services', 'availableMembers', 'canManage', 'appointments', 'cron', 'date', 'filterStaff', 'pendingMail'));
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
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',
                Rule::unique('booking_services')->where('workspace_id', $workspace->id)],
            'duration' => ['required', 'integer', 'between:15,240', 'multiple_of:15'],
            'buffer_before' => ['required', 'integer', 'between:0,120'],
            'buffer_after' => ['required', 'integer', 'between:0,120'],
            'notice_hours' => ['required', 'integer', 'between:0,168'],
            'cutoff_hours' => ['required', 'integer', 'between:0,168'],
            'horizon_days' => ['required', 'integer', 'between:7,90'],
            'staff' => ['required', 'array', 'list', 'max:50'],
            'staff.*' => ['required', 'integer', 'distinct'],
        ]);
        $staffIds = BookingStaff::query()->whereIn('id', $data['staff'])->where('workspace_id', $workspace->id)->active()->pluck('id');
        abort_unless($staffIds->count() === count($data['staff']), 404);
        unset($data['staff']);

        DB::transaction(function () use ($workspace, $data, $staffIds) {
            $service = new BookingService($data);
            $service->workspace()->associate($workspace)->save();
            $service->staff()->sync($staffIds);
        });

        return $this->backToDashboard('Service published.');
    }

    public function serviceVisibility(Request $request, int $service)
    {
        $workspace = $this->managedWorkspace();
        $data = $request->validate(['active' => ['required', 'boolean']]);
        BookingService::query()->where('workspace_id', $workspace->id)->findOrFail($service)->update($data);

        return $this->backToDashboard('Service visibility updated.');
    }

    public function availability(Request $request, int $staff)
    {
        $data = $request->validate(['hours' => ['required', 'array:1,2,3,4,5,6,7'], 'hours.*' => ['array:start,end'],
            'hours.*.start' => ['nullable', 'date_format:H:i'], 'hours.*.end' => ['nullable', 'date_format:H:i']]);
        $hours = [];
        foreach ($data['hours'] as $day => $interval) {
            $start = $interval['start'] ?? null;
            $end = $interval['end'] ?? null;
            if (! $start && ! $end) {
                continue;
            }
            if (! $start || ! $end || $start >= $end) {
                throw ValidationException::withMessages(['hours' => 'Enter an opening and a later closing time for each working day.']);
            }
            $hours[$day] = compact('start', 'end');
        }

        DB::transaction(fn () => $this->lockedStaff($request, $staff)->update(['weekly_hours' => $hours]), 3);

        return $this->backToDashboard('Weekly hours saved. Confirmed appointments keep their times.');
    }

    public function closeDate(Request $request, int $staff)
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        DB::transaction(function () use ($request, $staff, $data) {
            $profile = $this->lockedStaff($request, $staff);
            $day = CarbonImmutable::parse($data['date'], $profile->timezone)->startOfDay();
            abort_if(Booking::query()->where('booking_staff_id', $profile->id)->whereNull('cancelled_at')
                ->where('busy_from', '<', $day->addDay()->startOfDay()->timestamp)->where('busy_until', '>', $day->timestamp)
                ->exists(), 409, 'This date already has a confirmed appointment.');
            $profile->closures()->firstOrCreate(['local_date' => $data['date']]);
        }, 3);

        return $this->backToDashboard('Date closed.');
    }

    public function openDate(Request $request, int $staff, int $closure)
    {
        DB::transaction(fn () => $this->lockedStaff($request, $staff)->closures()->findOrFail($closure)->delete(), 3);

        return $this->backToDashboard('Closure removed.');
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
