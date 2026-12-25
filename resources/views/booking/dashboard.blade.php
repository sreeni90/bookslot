<x-layouts.app title="Bookings">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $cron ? 'Scheduled reminders are active.' : 'Scheduled reminders are paused. Enable cron to send them.' }}</p>
        @if ($services->contains('active', true))
            <a class="btn-secondary" href="{{ route('booking.services', $workspace->slug) }}">Public booking page</a>
        @endif
    </div>

    @include('booking.desk-calendar')

    @if ($pendingMail->isNotEmpty())
        <section class="card mb-5">
            <h2 class="text-lg font-semibold">Booking email outbox</h2>
            <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">Showing up to 20 pending or failed messages.</p>
            <ul class="mt-2 divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($pendingMail as $delivery)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                        <div>
                            <p class="break-all">{{ $delivery->recipient }}</p>
                            <p class="text-zinc-600 dark:text-zinc-300">{{ $delivery->tries }} attempts @if ($delivery->last_error_code) · {{ $delivery->last_error_code }} @endif</p>
                        </div>
                        <form method="post" action="{{ route('deliveries.retry', [$workspace->slug, $delivery->id]) }}">
                            @csrf
                            <button class="btn-secondary">Retry email</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($canManage)
        <section class="card mb-5">
            <h2 class="mb-3 text-lg font-semibold">Services</h2>
            <ul class="mb-4 divide-y divide-zinc-200 dark:divide-zinc-700">
                @foreach ($services as $service)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-3 text-sm">
                        <div>
                            @if ($service->active)
                                <a class="link" href="{{ route('booking.show', [$workspace->slug, $service->slug]) }}">{{ $service->name }}</a>
                            @else
                                {{ $service->name }}
                            @endif
                            <span class="ml-1 text-zinc-600 dark:text-zinc-300">{{ $service->duration }} min · {{ $service->active ? 'Published' : 'Paused' }}</span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a class="btn-secondary" href="{{ route('bookslot.services.edit', [$workspace->slug, $service->id]) }}" aria-label="Edit {{ $service->name }}">Edit</a>
                            <form method="post" action="{{ route('bookslot.services.visibility', [$workspace->slug, $service->id]) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="active" value="{{ $service->active ? 0 : 1 }}">
                                <button class="btn-secondary">{{ $service->active ? 'Pause' : 'Publish' }}</button>
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($staffList->isNotEmpty())
                <details @if ($errors->hasAny(['name', 'slug', 'description', 'duration', 'horizon_days', 'buffer_before', 'buffer_after', 'notice_hours', 'cutoff_hours', 'staff', 'staff.*'])) open @endif>
                    <summary class="cursor-pointer font-semibold">Add a service</summary>
                    <form method="post" action="{{ route('bookslot.services.store', $workspace->slug) }}" class="mt-3">
                        @csrf
                        @include('booking.service-fields', ['editingService' => null, 'selectedStaff' => []])
                        <button class="btn-primary">Publish service</button>
                    </form>
                </details>
            @else
                <p class="text-sm">Add a staff profile below before publishing your first service.</p>
            @endif
        </section>
    @endif

    <section class="card">
        <h2 class="mb-3 text-lg font-semibold">Staff availability</h2>
        @if ($canManage && $availableMembers->isNotEmpty())
            <details class="mb-4" @if ($staffList->isEmpty()) open @endif>
                <summary class="cursor-pointer font-semibold">Add a staff profile</summary>
                <form class="mt-3" method="post" action="{{ route('bookslot.staff.store', $workspace->slug) }}">
                    @csrf
                    <label class="mb-3 block text-sm font-medium">Workspace member
                        <select class="field-input" name="user_id" required>
                            @foreach ($availableMembers as $membership)
                                <option value="{{ $membership->user_id }}">{{ $membership->user->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <x-timezone-select :value="$workspace->timezone" id="staff-timezone" />
                    <button class="btn-primary">Add staff</button>
                </form>
            </details>
        @endif

        @forelse ($staffList as $profile)
            <details class="border-t border-zinc-200 py-4 dark:border-zinc-700" @if($staffList->count() === 1 || $errors->hasAny(['hours', 'block_date', 'block_start', 'block_end'])) open @endif>
                <summary class="cursor-pointer font-semibold">{{ $profile->user->name }} <span class="ml-2 text-sm font-normal">{{ $profile->timezone }}</span></summary>
                <div class="mt-3 grid gap-6 sm:grid-cols-2">
                    <form method="post" action="{{ route('bookslot.hours', [$workspace->slug, $profile->id]) }}">
                        @csrf @method('PUT')
                        <h3 class="mb-2 font-medium">Weekly hours</h3>
                        <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-300">Add up to three intervals per day in {{ $profile->timezone }}. Leave both times blank for unused intervals.</p>
                        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $index => $weekday)
                            @php($dayNumber = $index + 1)
                            <details class="border-b border-zinc-200 py-2 dark:border-zinc-700" @if ($profile->intervalsFor($dayNumber) || $errors->has('hours')) open @endif>
                                <summary class="cursor-pointer text-sm font-medium">{{ $weekday }}</summary>
                                <div class="mt-1 grid gap-2">
                                    @for ($row = 0; $row < 3; $row++)
                                        <div class="grid grid-cols-2 gap-2">
                                            @foreach (['start' => 'opens', 'end' => 'closes'] as $key => $label)
                                                <input class="field-input min-w-0" aria-label="{{ $weekday }} interval {{ $row + 1 }} {{ $label }}" type="time"
                                                    name="hours[{{ $dayNumber }}][{{ $row }}][{{ $key }}]" value="{{ $profile->intervalsFor($dayNumber)[$row][$key] ?? '' }}">
                                            @endforeach
                                        </div>
                                    @endfor
                                </div>
                            </details>
                        @endforeach
                        <button class="btn-secondary mt-3">Save weekly hours</button>
                    </form>
                    <div>
                        <h3 class="mb-2 font-medium">Closed dates</h3>
                        <form class="flex flex-wrap items-end gap-2" method="post" action="{{ route('bookslot.closures.store', [$workspace->slug, $profile->id]) }}">
                            @csrf
                            <label class="text-sm">Date to close<input class="field-input" type="date" name="date" required></label>
                            <button class="btn-secondary">Close date</button>
                        </form>
                        <ul class="mt-2">
                            @foreach ($profile->closures as $closure)
                                <li class="flex items-center justify-between gap-2 border-t border-zinc-200 py-2 text-sm dark:border-zinc-700">
                                    {{ $closure->local_date }}
                                    <form method="post" action="{{ route('bookslot.closures.destroy', [$workspace->slug, $profile->id, $closure->id]) }}">
                                        @csrf @method('DELETE')
                                        <button class="btn-secondary">Reopen</button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                        <h3 class="mt-6 mb-2 font-medium">Block part of a day</h3>
                        <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-300">Use {{ $profile->timezone }} local time.</p>
                        <form class="flex flex-wrap items-end gap-2" method="post" action="{{ route('bookslot.time-blocks.store', [$workspace->slug, $profile->id]) }}">
                            @csrf
                            <label class="text-sm">Date<input class="field-input" type="date" name="block_date" required></label>
                            <label class="text-sm">From<input class="field-input" type="time" name="block_start" required></label>
                            <label class="text-sm">Until<input class="field-input" type="time" name="block_end" required></label>
                            <button class="btn-secondary">Block time</button>
                        </form>
                        <ul class="mt-2">
                            @foreach ($profile->timeBlocks as $block)
                                <li class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200 py-2 text-sm dark:border-zinc-700">
                                    {{ \Carbon\CarbonImmutable::createFromTimestamp($block->starts_at, $profile->timezone)->format('D, j M Y · g:i a') }}
                                    to {{ \Carbon\CarbonImmutable::createFromTimestamp($block->ends_at, $profile->timezone)->format('g:i a') }}
                                    <form method="post" action="{{ route('bookslot.time-blocks.destroy', [$workspace->slug, $profile->id, $block->id]) }}">
                                        @csrf @method('DELETE')
                                        <button class="btn-secondary">Remove block</button>
                                    </form>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            </details>
        @empty
            <p class="text-sm text-zinc-600 dark:text-zinc-300">No staff profiles available.</p>
        @endforelse
    </section>
</x-layouts.app>
