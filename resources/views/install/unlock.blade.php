<x-layouts.guest title="Unlock setup">
    <form method="POST" action="{{ route('install.unlock') }}" class="card" autocomplete="off">
        <p class="mb-4 text-sm text-zinc-600 dark:text-zinc-300">Enter the setup secret you saved with your hosting file manager.</p>
        @csrf
        <x-field name="secret" type="password" label="Setup secret" required help="Paste the value from the private setup secret file." />
        <button class="btn-primary w-full">Continue</button>
    </form>
</x-layouts.guest>
