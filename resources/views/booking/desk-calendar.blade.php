<section class="card mb-5" aria-labelledby="desk-calendar-title">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 id="desk-calendar-title" class="text-lg font-semibold">Appointment calendar</h2>
            <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $calendar['first']->format('j M Y') }}@if ($calendarView === 'week') – {{ $calendar['last']->format('j M Y') }}@endif · {{ $workspace->timezone }}</p>
        </div>
        @if ($staffList->isNotEmpty())
            <a class="btn-primary" href="{{ route('bookslot.appointments.create', ['ws' => $workspace->slug, 'date' => $date, 'staff' => $filterStaff]) }}">New appointment</a>
        @endif
    </div>
    <form method="get" action="{{ route('bookslot.dashboard', $workspace->slug) }}" class="mb-4 flex flex-wrap items-end gap-3">
        <label class="grid gap-1 text-sm">Date
            <input class="field-input" name="date" type="date" value="{{ $date }}" required>
        </label>
        <div class="grid gap-1 text-sm">
            <label for="calendar-view">View</label>
            <select class="field-input" name="view" id="calendar-view">
                <option value="day" @selected($calendarView === 'day')>Day</option>
                <option value="week" @selected($calendarView === 'week')>Week</option>
            </select>
        </div>
        <div class="grid gap-1 text-sm">
            <label for="calendar-staff">Staff</label>
            <select class="field-input" name="staff" id="calendar-staff">
                <option value="">All visible staff</option>
                @foreach ($staffList as $profile)
                    <option value="{{ $profile->id }}" @selected($filterStaff === $profile->id)>{{ $profile->user->name }}</option>
                @endforeach
            </select>
        </div>
        <button class="btn-secondary">Update calendar</button>
    </form>
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Calendar dates">
        @foreach (['Previous' => $calendar['previous'], 'Today' => now($workspace->timezone)->toDateString(), 'Next' => $calendar['next']] as $label => $target)
            <a class="btn-secondary" href="{{ route('bookslot.dashboard', ['ws' => $workspace->slug, 'date' => $target, 'view' => $calendarView, 'staff' => $filterStaff]) }}">{{ $label }}</a>
        @endforeach
    </nav>
    <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
        @foreach ($calendar['days'] as $day)
            <section class="py-3">
                <h3 class="mb-2 text-sm font-semibold">{{ $day['date']->format('l, j F') }}</h3>
                @if (!$day['appointments'] && !$day['timeOff'])
                    <p class="text-sm text-zinc-600 dark:text-zinc-300">No appointments or time off.</p>
                @endif
                <ul class="space-y-2">
                    @foreach ($day['appointments'] as $appointment)
                        <li class="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-lg border border-zinc-200 px-3 py-2 text-sm dark:border-zinc-700">
                            <time class="font-semibold" datetime="{{ $appointment->startsIn($workspace->timezone)->toIso8601String() }}">{{ $appointment->startsIn($workspace->timezone)->format('g:i a T') }}</time>
                            <a class="link" href="{{ route('bookslot.appointments.show', [$workspace->slug, $appointment->id]) }}">{{ $appointment->guest_name }}</a>
                            <span class="break-words">{{ $appointment->serviceName() }} · {{ $appointment->staff->user->name }}</span>
                            <span class="ml-auto text-zinc-600 dark:text-zinc-300">{{ $appointment->statusLabel() }}</span>
                        </li>
                    @endforeach
                    @foreach ($day['timeOff'] as $block)
                        <li class="rounded-lg bg-zinc-100 px-3 py-2 text-sm dark:bg-zinc-900">
                            <span class="font-semibold">Time off</span> · {{ $block['staff'] }} ·
                            @if ($block['allDay'])
                                All day
                            @else
                                {{ $block['start']->format('g:i a T') }} to {{ $block['end']->format(($block['end']->toDateString() === $day['date']->toDateString() ? '' : 'D, j M · ').'g:i a T') }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</section>
