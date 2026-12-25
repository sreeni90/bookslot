<?php

namespace App\Actions\Booking;

use App\Models\Booking;
use App\Models\BookingService;
use App\Models\BookingStaff;
use Carbon\CarbonImmutable;
use DateTimeZone;

class Availability
{
    public const STEP = 900;

    /** Generate slots for a calendar date in the guest's timezone. */
    public function slots(BookingService $service, BookingStaff $staff, string $date, string $timezone, ?Booking $rescheduling = null, bool $staffBooking = false): array
    {
        $day = CarbonImmutable::parse($date, $timezone)->startOfDay();
        if ($day->toDateString() !== $date) {
            return [];
        }

        $startOfDay = $day->timestamp;
        $endOfDay = $day->addDay()->startOfDay()->timestamp;
        $notice = $staffBooking ? 0 : $service->notice_hours * 3600;
        $now = now()->timestamp;
        $earliest = $now + max($notice, 1);
        $latest = $now + $service->horizon_days * 86400;
        if ($endOfDay <= $earliest || $startOfDay > $latest) {
            return [];
        }

        $duration = $rescheduling ? $rescheduling->ends_at - $rescheduling->starts_at : $service->duration * 60;
        $before = $rescheduling ? $rescheduling->starts_at - $rescheduling->busy_from : $service->buffer_before * 60;
        $after = $rescheduling ? $rescheduling->busy_until - $rescheduling->ends_at : $service->buffer_after * 60;
        $zone = new DateTimeZone($staff->timezone);
        $closures = $staff->closures()
            ->whereBetween('local_date', [
                CarbonImmutable::createFromTimestamp($startOfDay - 86400, $zone)->toDateString(),
                CarbonImmutable::createFromTimestamp($endOfDay + 86400, $zone)->toDateString(),
            ])->pluck('local_date')->flip();
        $busy = Booking::query()->where('booking_staff_id', $staff->id)
            ->whereNull('cancelled_at')->where('busy_from', '<', $endOfDay + $duration + $after)
            ->where('busy_until', '>', $startOfDay - $before)
            ->when($rescheduling, fn ($query) => $query->whereKeyNot($rescheduling->id))
            ->get(['busy_from', 'busy_until']);
        $blocks = $staff->timeBlocks()->where('starts_at', '<', $endOfDay + $duration + $after)
            ->where('ends_at', '>', $startOfDay - $before)->get(['starts_at', 'ends_at']);

        $slots = [];
        // Iterate real instants. A repeated time is emitted twice with distinct offsets,
        // and a nonexistent local time can never become a slot.
        for ($start = $startOfDay; $start < $endOfDay; $start += self::STEP) {
            // Different quarters of an hour can be offset by timezone. Align the grid
            // to staff time, even when the guest's midnight has a different offset.
            $staffTime = CarbonImmutable::createFromTimestamp($start, $zone);
            if ($start < $earliest || $start > $latest || (int) $staffTime->minute % 15 !== 0) {
                continue;
            }

            $from = $start - $before;
            $until = $start + $duration + $after;
            $first = CarbonImmutable::createFromTimestamp($from, $zone);
            $last = CarbonImmutable::createFromTimestamp($until - 1, $zone);
            if ($first->toDateString() !== $last->toDateString() || $first->offset !== $last->offset
                || $closures->has($first->toDateString())) {
                continue;
            }

            $windows = $staff->intervalsFor($first->dayOfWeekIso);
            $startClock = $first->format('H:i');
            $endClock = $last->format('H:i');
            if (! array_any($windows, fn (array $window) => $startClock >= $window['start'] && $endClock < $window['end'])) {
                continue;
            }

            if ($busy->contains(fn (Booking $item) => $item->busy_from < $until && $item->busy_until > $from)
                || $blocks->contains(fn ($block) => $block->starts_at < $until && $block->ends_at > $from)) {
                continue;
            }

            $slots[$start] = [
                'starts_at' => $start,
                'ends_at' => $start + $duration,
                'busy_from' => $from,
                'busy_until' => $until,
                'label' => CarbonImmutable::createFromTimestamp($start, $timezone)->format('g:i a (P)'),
            ];
        }

        return $slots;
    }
}
