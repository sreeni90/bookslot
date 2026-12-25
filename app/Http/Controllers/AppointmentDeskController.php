<?php

namespace App\Http\Controllers;

use App\Actions\Booking\Availability;
use App\Actions\Booking\ManageAppointment;
use App\Enums\BookingOutcome;
use App\Models\BookingService;
use App\Support\AppointmentAccess;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AppointmentDeskController extends Controller
{
    public function __construct(
        private CurrentWorkspace $current,
        private Availability $availability,
        private ManageAppointment $appointments,
    ) {}

    public function create(Request $request)
    {
        $workspace = $this->current->workspace;
        $actor = $request->user();
        $filters = $request->validate([
            'service' => ['nullable', 'integer', 'min:1'],
            'staff' => ['nullable', 'integer', 'min:1'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $day = $filters['date'] ?? now($workspace->timezone)->toDateString();
        $staffIds = AppointmentAccess::staff($workspace, $actor)->active()->select('id');
        $eligible = fn (Builder $query) => $query->where('booking_staff.workspace_id', $workspace->id)
            ->whereIn('booking_staff.id', clone $staffIds);
        $services = BookingService::query()->where('workspace_id', $workspace->id)->where('active', true)
            ->whereHas('staff', $eligible)->orderBy('name')->get();
        $service = isset($filters['service']) ? $services->find($filters['service']) : $services->first();
        abort_if(isset($filters['service']) && ! $service, 404);
        $staffList = $service?->staff()->where($eligible)->with('user')->get() ?? collect();
        $staff = $staffList->find($filters['staff'] ?? 0) ?? $staffList->first();
        $slots = $staff ? $this->availability->slots($service, $staff, $day, $workspace->timezone, staffBooking: true) : [];
        $requestKey = (string) Str::uuid();

        return view('booking.make-appointment', compact('workspace', 'day', 'services', 'service', 'staffList', 'staff', 'slots', 'requestKey'));
    }

    public function store(Request $request)
    {
        $workspace = $this->current->workspace;
        $actor = $request->user();
        $data = $request->validate([
            'service' => ['required', 'integer', 'min:1'],
            'staff' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'integer', 'min:1', 'max:4102444800'],
            'terms_revision' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'request_key' => ['required', 'uuid'],
        ]);
        $staff = AppointmentAccess::staff($workspace, $actor)->active()->findOrFail($data['staff']);
        $service = BookingService::query()->where('workspace_id', $workspace->id)->where('active', true)
            ->findOrFail($data['service']);
        $data['timezone'] = $workspace->timezone;
        $key = hash('sha256', 'staff:'.$actor->id.'|'.$request->session()->token().'|'.$data['request_key']);
        $booking = $this->appointments->book($service, $staff->id, $data, $key, $actor);

        return redirect()->route('bookslot.appointments.show', [$workspace->slug, $booking->id], 303)
            ->with('status', 'Appointment booked.');
    }

    public function show(Request $request, int $appointment)
    {
        $workspace = $this->current->workspace;
        $booking = AppointmentAccess::bookings($workspace, $request->user())->with(['service', 'staff.user'])->findOrFail($appointment);
        $filters = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $day = $filters['date'] ?? $booking->startsIn($workspace->timezone)->toDateString();
        $eligible = $booking->service->active && $booking->service->staff()->active()
            ->where('booking_staff.workspace_id', $workspace->id)->whereKey($booking->booking_staff_id)->exists();
        $slots = $eligible && $booking->canStaffChange()
            ? $this->availability->slots($booking->service, $booking->staff, $day, $workspace->timezone, $booking, staffBooking: true)
            : [];
        unset($slots[$booking->starts_at]);

        return view('booking.staff-appointment', compact('workspace', 'booking', 'day', 'eligible', 'slots'));
    }

    public function update(Request $request, int $appointment)
    {
        $workspace = $this->current->workspace;
        $actor = $request->user();
        $booking = AppointmentAccess::bookings($workspace, $actor)->findOrFail($appointment);
        $data = $request->validate([
            'intent' => ['required', 'in:reschedule,cancel,completed,no_show'],
            'revision' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required_if:intent,reschedule', 'nullable', 'integer', 'min:1', 'max:4102444800'],
        ]);
        $revision = (int) $data['revision'];
        $message = match ($data['intent']) {
            'reschedule' => 'Appointment rescheduled.',
            'cancel' => 'Appointment cancelled.',
            default => 'Appointment outcome recorded.',
        };

        if ($outcome = BookingOutcome::tryFrom($data['intent'])) {
            $this->appointments->recordOutcome($booking, $revision, $outcome, $actor);
        } else {
            $this->appointments->change($booking, $revision, $data['intent'] === 'reschedule' ? (int) $data['starts_at'] : null, $actor);
        }

        return redirect()->route('bookslot.appointments.show', [$workspace->slug, $booking->id], 303)
            ->with('status', $message);
    }
}
