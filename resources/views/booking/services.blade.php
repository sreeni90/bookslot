<x-layouts.guest :title="$workspace->name">
    <p class="mb-5 text-zinc-600 dark:text-zinc-300">Select a service to see available appointments.</p>
    <div class="grid gap-3">
        @foreach ($services as $service)
            <a class="card block hover:border-teal-600 focus-visible:outline-2 focus-visible:outline-teal-600" href="{{ route('booking.show', [$workspace->slug, $service->slug]) }}">
                <span class="font-semibold">{{ $service->name }}</span>
                @if ($service->description)
                    <span class="mt-1 block break-words text-sm">{{ $service->description }}</span>
                @endif
                <span class="mt-1 block text-sm text-zinc-600 dark:text-zinc-300">{{ $service->duration }} minutes</span>
            </a>
        @endforeach
        {{ $services->links() }}
    </div>
</x-layouts.guest>
