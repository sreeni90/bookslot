<?php

namespace App\Support;

use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class DeskCalendar
{
    public static function build(Workspace $workspace, User $actor, string $date, string $view, ?int $staffFilter): array
    {
        $anchor = CarbonImmutable::parse($date, $workspace->timezone)->startOfDay();
        $week = $view === 'week';
        $first = $week ? $anchor->startOfWeek(CarbonInterface::MONDAY) : $anchor;
        $length = $week ? 7 : 1;
        $end = $first->addDays($length)->startOfDay();
        $days = [];
        for ($day = $first; $day < $end; $day = $day->addDay()->startOfDay()) {
            $days[$day->toDateString()] = ['date' => $day, 'appointments' => [], 'timeOff' => []];
        }

        $appointments = AppointmentAccess::bookings($workspace, $actor)->with(['service', 'staff.user'])
            ->when($staffFilter, fn ($query) => $query->where('booking_staff_id', $staffFilter))
            ->where('starts_at', '>=', $first->timestamp)->where('starts_at', '<', $end->timestamp)
            ->orderBy('starts_at')->orderBy('id')->get();
        foreach ($appointments as $booking) {
            $days[$booking->startsIn($workspace->timezone)->toDateString()]['appointments'][] = $booking;
        }

        // A staff member can use a different timezone from the calendar.
        $firstLocalDate = $first->subDays(2)->toDateString();
        $lastLocalDate = $end->addDays(2)->toDateString();
        $staff = AppointmentAccess::staff($workspace, $actor)->active()
            ->when($staffFilter, fn ($query) => $query->whereKey($staffFilter))
            ->with([
                'user',
                'closures' => fn ($query) => $query->whereBetween('local_date', [$firstLocalDate, $lastLocalDate]),
                'timeBlocks' => fn ($query) => $query->where('starts_at', '<', $end->timestamp)->where('ends_at', '>', $first->timestamp),
            ])->get();

        foreach ($staff as $person) {
            foreach ($person->closures as $closure) {
                $local = CarbonImmutable::parse($closure->local_date, $person->timezone)->startOfDay();
                self::addTimeOff($days, $person->user->name, $local->timestamp, $local->addDay()->startOfDay()->timestamp);
            }
            foreach ($person->timeBlocks as $block) {
                self::addTimeOff($days, $person->user->name, $block->starts_at, $block->ends_at);
            }
        }

        return [
            'first' => $first,
            'last' => $end->subDay(),
            'previous' => $first->subDays($length)->toDateString(),
            'next' => $end->toDateString(),
            'days' => $days,
        ];
    }

    private static function addTimeOff(array &$days, string $staff, int $from, int $until): void
    {
        foreach ($days as &$day) {
            $start = $day['date'];
            $end = $start->addDay()->startOfDay();
            if ($from < $end->timestamp && $until > $start->timestamp) {
                $day['timeOff'][] = [
                    'staff' => $staff,
                    'start' => CarbonImmutable::createFromTimestamp(max($from, $start->timestamp), $start->timezone),
                    'end' => CarbonImmutable::createFromTimestamp(min($until, $end->timestamp), $start->timezone),
                    'allDay' => $from <= $start->timestamp && $until >= $end->timestamp,
                ];
            }
        }
    }
}
