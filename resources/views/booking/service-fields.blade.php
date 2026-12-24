<div class="grid gap-x-4 sm:grid-cols-2">
    <x-field name="name" label="Service name" :value="$editingService?->name" maxlength="100" required />
    @if (! $editingService)
        <x-field name="slug" label="Booking URL slug" help="Use lowercase letters, numbers and hyphens." maxlength="60" required />
    @endif
    <x-field name="duration" label="Duration in minutes" type="number" :value="$editingService?->duration ?? 60" min="15" max="240" step="15" required />
    <x-field name="horizon_days" label="Booking window in days" type="number" :value="$editingService?->horizon_days ?? 60" min="7" max="90" required />
    <x-field name="buffer_before" label="Buffer before in minutes" type="number" :value="$editingService?->buffer_before ?? 0" min="0" max="120" required />
    <x-field name="buffer_after" label="Buffer after in minutes" type="number" :value="$editingService?->buffer_after ?? 0" min="0" max="120" required />
    <x-field name="notice_hours" label="Minimum notice in hours" type="number" :value="$editingService?->notice_hours ?? 24" min="0" max="168" required />
    <x-field name="cutoff_hours" label="Change cutoff in hours" type="number" :value="$editingService?->cutoff_hours ?? 24" min="0" max="168" required />
</div>
<label class="mb-4 block text-sm font-medium" for="service-description">Description <span class="font-normal">(optional)</span>
    <textarea id="service-description" name="description" class="field-input" rows="3" maxlength="500">{{ old('description', $editingService?->description) }}</textarea>
</label>
<fieldset class="mb-4 grid gap-2">
    <legend class="mb-2 text-sm font-medium">Eligible staff</legend>
    @forelse ($staffList as $profile)
        <label class="text-sm"><input type="checkbox" name="staff[]" value="{{ $profile->id }}" @checked(in_array($profile->id, (array) old('staff', $selectedStaff)))> {{ $profile->user->name }}</label>
    @empty
        <p class="text-sm">Add at least one active staff profile from Bookings.</p>
    @endforelse
</fieldset>
