<x-layouts.guest :title="$booking->cancelled_at ? 'Appointment cancelled' : 'Your appointment'">
    <section class="card mb-4">
        <h2 class="text-lg font-semibold">{{ $booking->serviceName() }}</h2>
        <p class="mt-1 text-sm">{{ $booking->workspace->name }} · {{ $booking->staff->user->name }}</p>
        <dl class="mt-4 grid gap-3 text-sm">
            <div><dt class="font-medium">Your time</dt><dd>{{ $booking->startsIn($booking->guest_timezone)->format('D, j M Y, g:i a T (P)') }}</dd></div>
            <div><dt class="font-medium">Staff time</dt><dd>{{ $booking->startsIn($booking->staff->timezone)->format('D, j M Y, g:i a T (P)') }}</dd></div>
            <div><dt class="font-medium">Duration</dt><dd>{{ intdiv($booking->ends_at - $booking->starts_at, 60) }} minutes</dd></div>
            <div><dt class="font-medium">Reference</dt><dd class="break-all font-mono text-xs">{{ $booking->reference }}</dd></div>
        </dl>
        @unless ($booking->cancelled_at)
            <a class="btn-secondary mt-4" href="{{ route('booking.calendar') }}">Download calendar event</a>
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-300">Import the file into your calendar. If the appointment changes, update the event there too.</p>
        @endunless
        @if (! $booking->cancelled_at && $booking->starts_at > now()->timestamp)
            <a class="mt-4 inline-block text-sm font-medium text-teal-700 underline dark:text-teal-300" href="{{ route('booking.exchange', $booking->token_encrypted) }}">Private appointment link</a>
            <p class="mt-1 text-xs text-zinc-600 dark:text-zinc-300">Keep this link private. You can use it from another device.</p>
        @endif
    </section>

    @if ($booking->canChange())
        @if ($eligible)
            <details class="card mb-4" @if(request()->has('date')) open @endif>
                <summary class="cursor-pointer font-semibold">Reschedule</summary>
                <form method="get" action="{{ route('booking.manage') }}" class="my-3 flex flex-wrap items-end gap-2">
                    <label class="grid gap-1 text-sm">New date<input class="field-input" type="date" name="date" value="{{ $day }}" required></label>
                    <button class="btn-secondary">Find times</button>
                </form>
                @if ($slots)
                    <form class="grid gap-3" method="post" action="{{ route('booking.change') }}">
                        @csrf
                        <input type="hidden" name="intent" value="reschedule">
                        <input type="hidden" name="revision" value="{{ $booking->revision }}">
                        <input type="hidden" name="reference" value="{{ $booking->reference }}">
                        <label class="grid gap-1 text-sm">New time ({{ $booking->guest_timezone }})
                            <select class="field-input" name="starts_at" required>
                                <option value="">Choose a time</option>
                                @foreach ($slots as $start => $slot)
                                    <option value="{{ $start }}">{{ $slot['label'] }}</option>
                                @endforeach
                            </select>
                        </label>
                        <button class="btn-primary justify-self-start">Confirm new time</button>
                    </form>
                @else
                    <p class="text-sm">No replacement times available on this date.</p>
                @endif
            </details>
        @endif
        <details class="card">
            <summary class="cursor-pointer font-semibold">Cancel appointment</summary>
            <p class="my-3 text-sm">This will release your time so someone else can book it.</p>
            <form method="post" action="{{ route('booking.change') }}">
                @csrf
                <input type="hidden" name="intent" value="cancel">
                <input type="hidden" name="revision" value="{{ $booking->revision }}">
                <input type="hidden" name="reference" value="{{ $booking->reference }}">
                <button class="btn-secondary">Confirm cancellation</button>
            </form>
        </details>
    @elseif (! $booking->cancelled_at)
        <p class="text-sm">The deadline for online changes has passed. Contact {{ $booking->workspace->name }} if you need help.</p>
    @endif
</x-layouts.guest>
