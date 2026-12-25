<?php

namespace App\Actions\Booking;

use App\Enums\BookingOutcome;
use App\Models\Booking;
use App\Models\BookingService;
use App\Models\BookingStaff;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\AppointmentAccess;
use App\Support\Outbox;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManageAppointment
{
    public function __construct(private Availability $availability) {}

    public function book(BookingService $service, int $staffId, array $input, string $requestKey, ?User $actor = null): Booking
    {
        $existing = Booking::query()->where('workspace_id', $service->workspace_id)
            ->where('request_key', $requestKey);
        $scope = fn (Booking $booking) => $this->replay($booking, $service, $staffId, $input);

        try {
            return DB::transaction(function () use ($service, $staffId, $input, $requestKey, $existing, $scope, $actor) {
                $staff = BookingStaff::lockSchedule($service->workspace_id, $staffId);

                if ($actor !== null) {
                    AppointmentAccess::authorize($service->workspace, $actor, $staff);
                }

                if ($booking = $existing->first()) {
                    return $scope($booking);
                }

                $service = BookingService::query()->whereKey($service->id)->where('active', true)->lockForUpdate()->firstOrFail();
                abort_unless($service->terms_revision === (int) $input['terms_revision'], 409, 'The service details have changed. Review the current times before confirming.');
                $this->requireEligibleStaff($service, $staff);
                $slot = $this->requireSlot($service, $staff, $input['starts_at'], $input['timezone'], staffBooking: $actor !== null);
                $booking = new Booking($slot + [
                    'workspace_id' => $service->workspace_id,
                    'booking_service_id' => $service->id,
                    'booking_staff_id' => $staff->id,
                    'reference' => (string) Str::uuid(),
                    'guest_name' => $input['name'],
                    'guest_email' => $input['email'],
                    'guest_timezone' => $input['timezone'],
                    'service_name' => $service->name,
                    'change_cutoff_hours' => $service->cutoff_hours,
                    'request_key' => $requestKey,
                    'revision' => 1,
                ]);
                $this->rotateToken($booking);
                $booking->save();
                if ($actor !== null) {
                    ActivityLogger::record($booking->workspace, $actor, 'booking.created_by_staff', $booking);
                }
                $this->notify($booking, 'confirmed');

                return $booking;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $booking = $existing->first();
            if (! $booking) {
                throw $exception;
            }

            return $scope($booking);
        }
    }

    private function replay(Booking $booking, BookingService $service, int $staffId, array $input): Booking
    {
        abort_unless($booking->booking_service_id === $service->id
            && $booking->booking_staff_id === $staffId
            && $booking->revision === 1
            && $booking->starts_at === (int) $input['starts_at']
            && $booking->guest_name === $input['name']
            && $booking->guest_email === $input['email']
            && $booking->guest_timezone === $input['timezone'], 409, 'Refresh the booking page before choosing a different time.');

        return $booking;
    }

    public function change(Booking $previous, int $revision, ?int $start, ?User $actor = null): Booking
    {
        return DB::transaction(function () use ($previous, $revision, $start, $actor) {
            $staff = BookingStaff::lockSchedule($previous->workspace_id, $previous->booking_staff_id);
            $booking = Booking::query()->findOrFail($previous->id);
            if ($actor !== null) {
                AppointmentAccess::authorize($booking->workspace, $actor, $staff);
            }
            $canChange = $actor !== null ? $booking->canStaffChange() : $booking->canChange();
            abort_unless($booking->revision === $revision && $canChange, 409, 'This appointment has changed or the change deadline has passed.');

            if ($start === null) {
                $booking->cancelled_at = now();
            } else {
                $service = BookingService::query()->whereKey($booking->booking_service_id)->lockForUpdate()->firstOrFail();
                abort_unless($service->active, 409, 'This service is no longer accepting bookings.');
                $this->requireEligibleStaff($service, $staff);
                $booking->fill($this->requireSlot($service, $staff, $start, $booking->guest_timezone, $booking, staffBooking: $actor !== null));
            }

            $booking->revision++;
            $this->rotateToken($booking);
            $booking->save();
            $event = $start === null ? 'cancelled' : 'rescheduled';
            if ($actor !== null) {
                ActivityLogger::record($booking->workspace, $actor, 'booking.'.$event.'_by_staff', $booking);
            }
            $this->notify($booking, $event);

            return $booking;
        }, 3);
    }

    public function recordOutcome(Booking $previous, int $revision, BookingOutcome $outcome, User $actor): Booking
    {
        return DB::transaction(function () use ($previous, $revision, $outcome, $actor) {
            $staff = BookingStaff::lockSchedule($previous->workspace_id, $previous->booking_staff_id);
            $booking = Booking::query()->findOrFail($previous->id);
            AppointmentAccess::authorize($booking->workspace, $actor, $staff);

            abort_unless($booking->revision === $revision && $booking->canRecordOutcome(), 409, 'The appointment must end before recording its outcome.');

            $booking->outcome = $outcome;
            $booking->revision++;
            $booking->save();
            ActivityLogger::record($booking->workspace, $actor, 'booking.'.$outcome->value, $booking);

            return $booking;
        }, 3);
    }

    public function notify(Booking $booking, string $type): void
    {
        $delivery = Outbox::record(
            $booking->workspace,
            "booking:{$booking->id}:{$booking->revision}:{$type}",
            $booking->guest_email,
            'booking',
            $booking,
        );
        Outbox::sendAfterCommit($delivery);
    }

    private function rotateToken(Booking $booking): void
    {
        $token = Str::random(64);
        $booking->token_hash = hash('sha256', $token);
        $booking->token_encrypted = $token;
    }

    private function requireEligibleStaff(BookingService $service, BookingStaff $staff): void
    {
        abort_unless($service->staff()->active()->where('booking_staff.workspace_id', $service->workspace_id)
            ->whereKey($staff->id)->lockForUpdate()->first(['booking_staff.id']), 404);
    }

    private function requireSlot(BookingService $service, BookingStaff $staff, int $start, string $timezone, ?Booking $rescheduling = null, bool $staffBooking = false): array
    {
        $date = CarbonImmutable::createFromTimestamp($start, $timezone)->toDateString();
        $slot = $this->availability->slots($service, $staff, $date, $timezone, $rescheduling, $staffBooking)[$start] ?? null;
        abort_unless($slot, 409, 'This time is unavailable. Refresh the appointment page for current times.');
        unset($slot['label']);

        return $slot;
    }
}
