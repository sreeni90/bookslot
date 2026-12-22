<?php

namespace App\Http\Controllers;

use App\Http\Requests\InstallRequest;
use App\Support\Installation;
use App\Support\Installer;
use App\Support\Preflight;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The browser installer. It stays closed until a setup secret exists in a
 * private file, and closes for good once setup finishes.
 */
class InstallController extends Controller
{
    private function guard(): ?Response
    {
        return match (true) {
            Installation::state() === Installation::INSTALLED => abort(404),
            Installation::state() === Installation::UNKNOWN => response()->view('errors.unavailable', [], 503),
            ! Installation::secretExists() => response()->view('install.locked', [], 403),
            default => null,
        };
    }

    private function unlocked(Request $request): bool
    {
        $fingerprint = Installation::secretFingerprint();

        $grant = $request->session()->get('installer.unlocked');

        return $fingerprint !== null && is_array($grant)
            && $grant['expires'] > now()->timestamp
            && $grant['origin'] === $request->getSchemeAndHttpHost()
            && hash_equals($fingerprint, $grant['fingerprint']);
    }

    public function show(Request $request): View|Response
    {
        if ($blocked = $this->guard()) {
            return $blocked;
        }

        if (! $this->unlocked($request)) {
            return view('install.unlock');
        }

        $checks = Preflight::run($request->server('DOCUMENT_ROOT'));

        return view('install.setup', [
            'checks' => $checks,
            'passes' => Preflight::passes($checks),
            'resuming' => ! empty(Installation::journal()['steps'] ?? []),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function unlock(Request $request): RedirectResponse|Response
    {
        if ($blocked = $this->guard()) {
            return $blocked;
        }

        $request->validate(['secret' => ['required', 'string', 'max:512']]);

        $fingerprint = Installation::secretFingerprint();
        $submitted = hash('sha256', trim($request->string('secret')->toString()));
        if ($fingerprint === null || ! hash_equals($fingerprint, $submitted)) {
            $request->session()->forget('installer.unlocked');
            throw ValidationException::withMessages(['secret' => 'That setup secret is not correct.']);
        }

        $request->session()->regenerate(true);
        $request->session()->put('installer.unlocked', [
            'fingerprint' => $fingerprint,
            'origin' => $request->getSchemeAndHttpHost(),
            'expires' => now()->addMinutes(20)->timestamp,
        ]);

        return redirect()->route('install.show')->setStatusCode(303);
    }

    public function store(Request $request, Installer $installer): RedirectResponse|Response
    {
        if ($blocked = $this->guard()) {
            return $blocked;
        }
        abort_unless($this->unlocked($request), 403);

        if (! Preflight::passes(Preflight::run($request->server('DOCUMENT_ROOT')))) {
            throw ValidationException::withMessages(['preflight' => 'Fix the failed checks before continuing.']);
        }

        $installer->run(app(InstallRequest::class)->validated(), $request->session()->get('installer.unlocked.fingerprint'));

        $request->session()->invalidate();

        return redirect('/login')->with('status', 'Setup is complete. Sign in with the owner account.')->setStatusCode(303);
    }
}
