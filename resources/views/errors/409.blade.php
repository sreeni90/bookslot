<x-layouts.guest title="Appointment update conflict">
    <p class="mb-5 text-zinc-700 dark:text-zinc-300">{{ $exception->getMessage() ?: 'This record changed while you were working. Return to the previous page and try again.' }}</p>
    @if(request()->routeIs('booking.store'))
        <a class="btn-secondary" href="{{ route('booking.show', request()->route()->parameters()) }}">See current times</a>
    @elseif(request()->routeIs('booking.change'))
        <a class="btn-secondary" href="{{ route('booking.manage') }}">View appointment</a>
    @elseif(request()->routeIs('bookslot.appointments.store'))
        <a class="btn-secondary" href="{{ route('bookslot.appointments.create', $currentWorkspace->slug) }}">Find another time</a>
    @elseif(request()->routeIs('bookslot.appointments.update'))
        <a class="btn-secondary" href="{{ route('bookslot.appointments.show', [$currentWorkspace->slug, request()->route('appointment')]) }}">Reload appointment</a>
    @elseif(request()->routeIs('bookslot.services.update'))
        <a class="btn-secondary" href="{{ route('bookslot.services.edit', [$currentWorkspace->slug, request()->route('service')]) }}">Reopen service editor</a>
    @elseif(isset($currentWorkspace))
        <a class="btn-secondary" href="{{ route('bookslot.dashboard', $currentWorkspace->slug) }}">Return to bookings</a>
    @endif
</x-layouts.guest>
