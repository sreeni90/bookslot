<x-layouts.app :title="$booking->serviceName()">
    <a class="link mb-4 inline-block" href="{{ route('bookslot.dashboard', ['ws' => $workspace->slug, 'date' => $booking->startsIn($workspace->timezone)->toDateString(), 'view' => 'day']) }}">Back to calendar</a>
    <section class="card mb-4">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="font-semibold">Guest</dt><dd class="break-words">{{ $booking->guest_name }}</dd><dd class="break-all">{{ $booking->guest_email }}</dd></div>
            <div><dt class="font-semibold">Staff</dt><dd>{{ $booking->staff->user->name }}</dd></div>
            <div><dt class="font-semibold">Appointment</dt><dd>{{ $booking->startsIn($workspace->timezone)->format('D, j M Y · g:i a T') }} · {{ intdiv($booking->ends_at - $booking->starts_at, 60) }} min</dd></div>
            <div><dt class="font-semibold">Status</dt><dd>{{ $booking->statusLabel() }}</dd></div>
        </dl>
    </section>

    @if ($booking->canStaffChange())
        @if ($eligible)
            <section class="card mb-4">
                <h2 class="mb-3 font-semibold">Reschedule</h2>
                <form class="mb-4 flex flex-wrap items-end gap-2" method="get" action="{{ route('bookslot.appointments.show', [$workspace->slug, $booking->id]) }}">
                    <label class="text-sm">New date
                        <input class="field-input" type="date" name="date" value="{{ $day }}" required>
                    </label>
                    <button class="btn-secondary">Find times</button>
                </form>
                @if ($slots)
                    <form class="flex flex-wrap items-end gap-2" method="post" action="{{ route('bookslot.appointments.update', [$workspace->slug, $booking->id]) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="revision" value="{{ $booking->revision }}">
                        <input type="hidden" name="intent" value="reschedule">
                        <div class="text-sm">
                            <label for="replacement-time">New time ({{ $workspace->timezone }})</label>
                            <select class="field-input" name="starts_at" id="replacement-time" required>
                                <option value="">Choose a time</option>
                                @foreach ($slots as $start => $slot)
                                    <option value="{{ $start }}">{{ $slot['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="btn-primary">Confirm new time</button>
                    </form>
                @else
                    <p class="text-sm">No replacement times on this date.</p>
                @endif
            </section>
        @endif
        <details class="card">
            <summary class="cursor-pointer font-semibold">Cancel appointment</summary>
            <p class="my-3 text-sm">This will release the time so it can be booked again.</p>
            <form method="post" action="{{ route('bookslot.appointments.update', [$workspace->slug, $booking->id]) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $booking->revision }}">
                <input type="hidden" name="intent" value="cancel">
                <button class="btn-danger">Confirm cancellation</button>
            </form>
        </details>
    @elseif ($booking->canRecordOutcome())
        <section class="card">
            <h2 class="font-semibold">Record outcome</h2>
            <form class="mt-3 flex flex-wrap gap-2" method="post" action="{{ route('bookslot.appointments.update', [$workspace->slug, $booking->id]) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="revision" value="{{ $booking->revision }}">
                <button class="btn-primary" name="intent" value="completed">Mark completed</button>
                <button class="btn-secondary" name="intent" value="no_show">Mark no-show</button>
            </form>
        </section>
    @endif
</x-layouts.app>
