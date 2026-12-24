<x-layouts.app title="Edit service">
    <div class="card">
        <h2 class="text-lg font-semibold">{{ $editingService->name }}</h2>
        <p class="mt-1 text-sm break-words text-zinc-600 dark:text-zinc-300">Booking URL <span class="font-mono">/book/{{ $workspace->slug }}/{{ $editingService->slug }}</span></p>
        <p class="my-4 text-sm text-zinc-600 dark:text-zinc-300">New bookings use these settings. Existing appointments keep their service name, duration, buffers and change cutoff.</p>
        <form method="post" action="{{ route('bookslot.services.update', [$workspace->slug, $editingService->id]) }}">
            @csrf @method('PUT')
            <input type="hidden" name="terms_revision" value="{{ old('terms_revision', $editingService->terms_revision) }}">
            @include('booking.service-fields')
            <div class="flex flex-wrap gap-2">
                <button class="btn-primary">Save service</button>
                <a class="btn-secondary" href="{{ route('bookslot.dashboard', $workspace->slug) }}">Back to bookings</a>
            </div>
        </form>
    </div>
</x-layouts.app>
