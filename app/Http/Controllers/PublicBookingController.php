<?php

namespace App\Http\Controllers;

use App\Actions\Booking\Availability;
use App\Actions\Booking\ManageAppointment;
use App\Models\Booking;
use App\Models\BookingService;
use App\Models\Workspace;
use App\Support\AppointmentCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicBookingController extends Controller
{
    public function __construct(private Availability $availability, private ManageAppointment $appointments) {}

    public function index(string $site)
    {
        $workspace = Workspace::query()->where('slug', $site)->firstOrFail();
        $services = BookingService::query()->where('workspace_id', $workspace->id)->where('active', true)
            ->whereHas('staff', fn ($query) => $query->active())
            ->orderBy('name')->paginate(20);
        abort_if($services->total() === 0, 404);

        return view('booking.services', compact('workspace', 'services'));
    }

    public function show(Request $request, string $site, string $serviceSlug)
    {
        $service = $this->service($site, $serviceSlug);
        $workspace = $service->workspace;
        $staff = $service->staff()->where('booking_staff.workspace_id', $workspace->id)->active()->with('user')->orderBy('booking_staff.id')->get();
        $query = validator($request->query(), [
            'staff' => ['sometimes', 'integer'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'timezone' => ['sometimes', 'timezone:all'],
        ])->validate();
        $timezone = $query['timezone'] ?? $workspace->timezone;
        $day = $query['date'] ?? now($timezone)->addHours($service->notice_hours)->toDateString();
        $selected = isset($query['staff']) ? $staff->find($query['staff']) : $staff->first();
        abort_if(isset($query['staff']) && ! $selected, 404);
        $slots = $selected ? $this->availability->slots($service, $selected, $day, $timezone) : [];
        $requestKey = (string) Str::uuid();

        return view('booking.public', compact('service', 'workspace', 'staff', 'timezone', 'day', 'selected', 'slots', 'requestKey'));
    }

    public function store(Request $request, string $site, string $serviceSlug)
    {
        $service = $this->service($site, $serviceSlug);
        $input = $request->validate([
            'staff' => ['required', 'integer', 'min:1'],
            'starts_at' => ['required', 'integer', 'min:1', 'max:4102444800'],
            'timezone' => ['required', 'timezone:all'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'request_key' => ['required', 'uuid'],
            'terms_revision' => ['required', 'integer', 'min:1'],
        ]);

        $key = hash('sha256', $request->session()->token().'|'.$input['request_key']);
        $booking = $this->appointments->book($service, (int) $input['staff'], $input, $key);
        $this->grant($request, $booking);

        return redirect()->route('booking.manage', [], 303);
    }

    public function exchange(Request $request, string $token)
    {
        $booking = Booking::query()->where('token_hash', hash('sha256', $token))->firstOrFail();
        abort_if($booking->starts_at + 86400 < now()->timestamp, 404);
        $request->session()->regenerate(true);
        $this->grant($request, $booking);

        return redirect()->route('booking.manage', [], 303);
    }

    public function manage(Request $request)
    {
        $booking = $this->authorizedBooking($request)->load(['workspace', 'service', 'staff.user']);
        $day = validator($request->query(), ['date' => ['sometimes', 'date_format:Y-m-d']])->validate()['date']
            ?? $booking->startsIn($booking->guest_timezone)->toDateString();
        $eligible = $booking->service->active
            && $booking->service->staff()->active()->whereKey($booking->booking_staff_id)->exists();
        $slots = $booking->canChange() && $eligible
            ? $this->availability->slots($booking->service, $booking->staff, $day, $booking->guest_timezone, $booking)
            : [];
        unset($slots[$booking->starts_at]);

        return view('booking.manage', compact('booking', 'slots', 'day', 'eligible'));
    }

    public function calendar(Request $request)
    {
        $booking = $this->authorizedBooking($request);
        abort_if($booking->cancelled_at !== null, 404);

        return response(AppointmentCalendar::event($booking), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="bookslot-appointment.ics"',
        ]);
    }

    public function change(Request $request)
    {
        $booking = $this->authorizedBooking($request);
        $data = $request->validate([
            'intent' => ['required', 'in:cancel,reschedule'],
            'starts_at' => ['required_if:intent,reschedule', 'nullable', 'integer', 'min:1', 'max:4102444800'],
            'revision' => ['required', 'integer', 'min:1'],
            'reference' => ['required', 'uuid'],
        ]);
        abort_unless($booking->reference === $data['reference'], 409, 'The appointment changed in another tab. Reopen its private link to continue.');
        $start = $data['intent'] === 'reschedule' ? (int) $data['starts_at'] : null;
        $updated = $this->appointments->change($booking, (int) $data['revision'], $start);
        $this->grant($request, $updated);

        return redirect()->route('booking.manage', [], 303)
            ->with('status', $start === null ? 'Appointment cancelled.' : 'Appointment rescheduled.');
    }

    private function service(string $site, string $serviceSlug): BookingService
    {
        return BookingService::query()->whereHas('workspace', fn ($query) => $query->where('slug', $site))
            ->where('slug', $serviceSlug)->where('active', true)->with('workspace')->firstOrFail();
    }

    private function grant(Request $request, Booking $booking): void
    {
        $request->session()->put('bookslot.guest', [
            'id' => $booking->id,
            'revision' => $booking->revision,
            'expires' => now()->addMinutes(30)->timestamp,
        ]);
    }

    private function authorizedBooking(Request $request): Booking
    {
        $grant = $request->session()->get('bookslot.guest');
        abort_unless($grant && $grant['expires'] > now()->timestamp, 404);

        return Booking::query()->whereKey($grant['id'])->where('revision', $grant['revision'])->firstOrFail();
    }
}
