<x-layouts.guest :title="$service->name">
    <div class="mb-5 flex flex-wrap gap-x-3 text-sm text-zinc-600 dark:text-zinc-300">
        <a class="font-medium text-teal-700 underline dark:text-teal-300" href="{{ route('booking.services', $workspace->slug) }}">{{ $workspace->name }}</a>
        <span>{{ $service->duration }} minutes</span>
    </div>

    @if ($service->description)
        <p class="mb-5 whitespace-pre-line break-words">{{ $service->description }}</p>
    @endif

    @if ($staff->isEmpty())
        <p>No staff are currently available for this service.</p>
    @else
        <form class="card mb-4 grid gap-3" method="get" action="{{ route('booking.show', [$workspace->slug, $service->slug]) }}">
            <label class="grid gap-1 text-sm font-medium">Staff member
                <select class="field-input" name="staff">
                    @foreach ($staff as $person)
                        <option value="{{ $person->id }}" @selected($person->id === $selected->id)>{{ $person->user->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 text-sm font-medium">Date
                <input class="field-input" type="date" name="date" value="{{ $day }}" required>
            </label>
            <x-timezone-select name="timezone" :value="$timezone" />
            <button class="btn-secondary justify-self-start">Find times</button>
        </form>

        <section class="card">
            <h2 class="mb-1 font-semibold">{{ \Carbon\CarbonImmutable::parse($day)->format('l, j F Y') }}</h2>
            <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-300">Times shown in {{ $timezone }}</p>
            @if ($slots)
                <form class="grid gap-4" method="post" action="{{ route('booking.store', [$workspace->slug, $service->slug]) }}">
                    @csrf
                    <input type="hidden" name="staff" value="{{ $selected->id }}">
                    <input type="hidden" name="timezone" value="{{ $timezone }}">
                    <input type="hidden" name="terms_revision" value="{{ $service->terms_revision }}">
                    <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
                    <fieldset>
                        <legend class="mb-2 text-sm font-medium">Available times</legend>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($slots as $start => $slot)
                                <label class="cursor-pointer rounded-md border border-zinc-200 px-2 py-2 text-sm has-checked:border-teal-600 has-checked:bg-teal-50 dark:border-zinc-600 dark:has-checked:bg-teal-950">
                                    <input class="accent-teal-700" type="radio" name="starts_at" value="{{ $start }}" @checked(old('starts_at') == $start) required>
                                    {{ $slot['label'] }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <x-field name="name" label="Your name" autocomplete="name" maxlength="100" required />
                    <x-field name="email" label="Email address" type="email" autocomplete="email" maxlength="254" required />
                    <button class="btn-primary justify-self-start">Confirm appointment</button>
                </form>
            @else
                <p>No times available on this date. Choose another date or staff member.</p>
            @endif
        </section>
    @endif
</x-layouts.guest>
