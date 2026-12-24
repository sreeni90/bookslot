<?php

namespace App\Actions\Booking;

use App\Models\Booking;
use App\Models\BookingStaff;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Validation\ValidationException;

class StaffTimeOff
{
    /** Call within a transaction holding the staff schedule lock. */
    public function closeDate(BookingStaff $staff, string $date): void
    {
        $day = CarbonImmutable::parse($date, $staff->timezone)->startOfDay();
        if ($day->toDateString() !== $date) {
            throw ValidationException::withMessages(['date' => 'This date does not exist in the staff timezone.']);
        }

        $this->requireNoAppointments($staff, $day->timestamp, $day->addDay()->startOfDay()->timestamp);
        $staff->closures()->firstOrCreate(['local_date' => $date]);
    }

    /** Call within a transaction holding the staff schedule lock. */
    public function blockTime(BookingStaff $staff, string $date, string $start, string $end): void
    {
        $zone = new DateTimeZone($staff->timezone);
        $startsAt = $this->localTimestamp($date.' '.$start, $zone, 'block_start');
        $endsAt = $this->localTimestamp($date.' '.$end, $zone, 'block_end');

        $this->requireNoAppointments($staff, $startsAt, $endsAt);
        $staff->timeBlocks()->firstOrCreate(['starts_at' => $startsAt, 'ends_at' => $endsAt]);
    }

    private function requireNoAppointments(BookingStaff $staff, int $from, int $until): void
    {
        $conflict = Booking::query()->where('booking_staff_id', $staff->id)
            ->whereNull('cancelled_at')->where('busy_from', '<', $until)->where('busy_until', '>', $from)->exists();

        abort_if($conflict, 409, 'This time overlaps a confirmed appointment or its buffer.');
    }

    private function localTimestamp(string $wallTime, DateTimeZone $zone, string $field): int
    {
        $wall = CarbonImmutable::parse($wallTime, 'UTC')->timestamp;
        $transitions = $zone->getTransitions($wall - 86400, $wall + 86400);
        // Offset-only timezone identifiers do not expose transitions.
        $offsets = $transitions === false ? [$zone->getOffset(new \DateTimeImmutable('@'.$wall))] : array_column($transitions, 'offset');
        $matching = [];
        foreach (array_unique($offsets) as $offset) {
            $candidate = $wall - $offset;
            if (CarbonImmutable::createFromTimestamp($candidate, $zone)->format('Y-m-d H:i') === $wallTime) {
                $matching[] = $candidate;
            }
        }

        if (count($matching) !== 1) {
            throw ValidationException::withMessages([$field => 'Choose a time outside the clock change in the staff timezone.']);
        }

        return $matching[0];
    }
}
