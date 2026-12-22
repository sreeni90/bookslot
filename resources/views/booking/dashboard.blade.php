<x-layouts.app title="Bookings">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $cron ? 'Scheduled reminders are active.' : 'Scheduled reminders are paused. Enable cron to send them.' }}</p>
        @if ($services->contains('active', true))
            <a class="btn-secondary" href="{{ route('booking.services', $workspace->slug) }}">Public booking page</a>
        @endif
    </div>

    <section class="card mb-5">
        <h2 class="mb-3 text-lg font-semibold">Appointment calendar</h2>
        <form method="get" action="{{ route('bookslot.dashboard', $workspace->slug) }}" class="mb-4 flex flex-wrap items-end gap-3">
            <label class="grid gap-1 text-sm">Date ({{ $workspace->timezone }})
                <input class="field-input" name="date" type="date" value="{{ $date }}">
            </label>
            <label class="grid gap-1 text-sm">Staff
                <select class="field-input" name="staff">
                    <option value="">All visible staff</option>
                    @foreach ($staffList as $profile)
                        <option value="{{ $profile->id }}" @selected($filterStaff === $profile->id)>{{ $profile->user->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="btn-secondary">Filter</button>
        </form>
        <ul class="divide-y divide-zinc-200 dark:divide-zinc-700">
            @forelse ($appointments as $appointment)
                <li class="grid gap-2 py-3 text-sm sm:grid-cols-[1fr_1fr_auto]">
                    <div>
                        <p class="font-medium">{{ $appointment->startsIn($workspace->timezone)->format('D, j M · g:i a T') }}</p>
                        <p>{{ $appointment->service->name }} · {{ $appointment->staff->user->name }}</p>
                    </div>
                    <div class="min-w-0">
                        <p class="break-words">{{ $appointment->guest_name }}</p>
                        <p class="break-all text-zinc-600 dark:text-zinc-300">{{ $appointment->guest_email }}</p>
                    </div>
                    <span class="font-medium">{{ $appointment->cancelled_at ? 'Cancelled' : ($appointment->ends_at < now()->timestamp ? 'Past' : 'Confirmed') }}</span>
                </li>
            @empty
                <li class="py-3 text-sm text-zinc-600 dark:text-zinc-300">No appointments for the selected filters.</li>
            @endforelse
        </ul>
        {{ $appointments->links() }}
    </section>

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
                        <form method="post" action="{{ route('bookslot.services.visibility', [$workspace->slug, $service->id]) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="active" value="{{ $service->active ? 0 : 1 }}">
                            <button class="btn-secondary">{{ $service->active ? 'Pause' : 'Publish' }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            @if ($staffList->isNotEmpty())
                <details @if ($errors->hasAny(['name', 'slug', 'duration', 'staff.*'])) open @endif>
                    <summary class="cursor-pointer font-semibold">Add a service</summary>
                    <form method="post" action="{{ route('bookslot.services.store', $workspace->slug) }}" class="mt-3">
                        @csrf
                        <div class="grid gap-x-4 sm:grid-cols-2">
                            <x-field name="name" label="Service name" maxlength="100" required />
                            <x-field name="slug" label="Booking URL slug" help="Use lowercase letters, numbers and hyphens." maxlength="60" required />
                            <x-field name="duration" label="Duration in minutes" type="number" value="60" min="15" max="240" step="15" required />
                            <x-field name="horizon_days" label="Booking window in days" type="number" value="60" min="7" max="90" required />
                            <x-field name="buffer_before" label="Buffer before in minutes" type="number" value="0" min="0" max="120" required />
                            <x-field name="buffer_after" label="Buffer after in minutes" type="number" value="0" min="0" max="120" required />
                            <x-field name="notice_hours" label="Minimum notice in hours" type="number" value="24" min="0" max="168" required />
                            <x-field name="cutoff_hours" label="Change cutoff in hours" type="number" value="24" min="0" max="168" required />
                        </div>
                        <fieldset class="mb-4 grid gap-2">
                            <legend class="mb-2 text-sm font-medium">Eligible staff</legend>
                            @foreach ($staffList as $profile)
                                <label class="text-sm"><input type="checkbox" name="staff[]" value="{{ $profile->id }}" @checked(in_array($profile->id, old('staff', [])))> {{ $profile->user->name }}</label>
                            @endforeach
                        </fieldset>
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
            <details class="border-t border-zinc-200 py-4 dark:border-zinc-700" @if($staffList->count() === 1 || $errors->has('hours')) open @endif>
                <summary class="cursor-pointer font-semibold">{{ $profile->user->name }} <span class="ml-2 text-sm font-normal">{{ $profile->timezone }}</span></summary>
                <div class="mt-3 grid gap-6 sm:grid-cols-2">
                    <form method="post" action="{{ route('bookslot.hours', [$workspace->slug, $profile->id]) }}">
                        @csrf @method('PUT')
                        <h3 class="mb-2 font-medium">Weekly hours</h3>
                        <p class="mb-3 text-sm text-zinc-600 dark:text-zinc-300">Leave both times blank on days off.</p>
                        @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $index => $weekday)
                            @php($dayNumber = $index + 1)
                            <div class="grid grid-cols-[2.4rem_1fr_1fr] items-center gap-2 text-sm">
                                <span>{{ $weekday }}</span>
                                @foreach (['start' => 'opens', 'end' => 'closes'] as $key => $label)
                                    <input class="field-input min-w-0" aria-label="{{ $weekday }} {{ $label }}" type="time"
                                        name="hours[{{ $dayNumber }}][{{ $key }}]" value="{{ $profile->weekly_hours[$dayNumber][$key] ?? '' }}">
                                @endforeach
                            </div>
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
                    </div>
                </div>
            </details>
        @empty
            <p class="text-sm text-zinc-600 dark:text-zinc-300">No staff profiles available.</p>
        @endforelse
    </section>
</x-layouts.app>
