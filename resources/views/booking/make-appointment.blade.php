<x-layouts.app title="New appointment">
    <a class="link mb-4 inline-block" href="{{ route('bookslot.dashboard', $workspace->slug) }}">Back to calendar</a>
    @if ($services->isEmpty())
        <p class="card">You need a published service and an eligible staff member before booking.</p>
    @else
        <form class="card mb-4 flex flex-wrap items-end gap-3" method="get" action="{{ route('bookslot.appointments.create', $workspace->slug) }}">
            <div class="text-sm font-medium">
                <label for="desk-service">Service</label>
                <select class="field-input" name="service" id="desk-service">
                    @foreach ($services as $item)
                        <option value="{{ $item->id }}" @selected($item->id === $service?->id)>{{ $item->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="text-sm font-medium">
                <label for="desk-staff">Staff</label>
                <select class="field-input" name="staff" id="desk-staff">
                    @foreach ($staffList as $person)
                        <option value="{{ $person->id }}" @selected($person->id === $staff?->id)>{{ $person->user->name }}</option>
                    @endforeach
                </select>
            </div>
            <label class="text-sm font-medium">Date
                <input class="field-input" type="date" name="date" value="{{ $day }}" required>
            </label>
            <button class="btn-secondary">Find times</button>
        </form>
        <section class="card max-w-xl">
            <h2 class="font-semibold">{{ $service->name }} @if ($staff) with {{ $staff->user->name }} @endif</h2>
            <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-300">{{ $day }} · {{ $workspace->timezone }} · {{ $service->duration }} minutes</p>
            @if ($slots)
                <form method="post" action="{{ route('bookslot.appointments.store', $workspace->slug) }}">
                    @csrf
                    <input type="hidden" name="service" value="{{ $service->id }}">
                    <input type="hidden" name="staff" value="{{ $staff->id }}">
                    <input type="hidden" name="terms_revision" value="{{ $service->terms_revision }}">
                    <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
                    <div class="mb-4 text-sm font-medium">
                        <label for="desk-start">Time</label>
                        <select class="field-input" name="starts_at" id="desk-start" required>
                            <option value="">Choose a time</option>
                            @foreach ($slots as $start => $slot)
                                <option value="{{ $start }}" @selected(old('starts_at') == $start)>{{ $slot['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <x-field name="name" label="Guest name" maxlength="100" required />
                    <x-field name="email" type="email" label="Guest email" maxlength="254" required />
                    <button class="btn-primary">Book appointment</button>
                </form>
            @else
                <p>No available times on this date. Try a different date or staff member.</p>
            @endif
        </section>
    @endif
</x-layouts.app>
