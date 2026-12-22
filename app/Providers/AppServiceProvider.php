<?php

namespace App\Providers;

use App\Http\Middleware\ResolveWorkspace;
use App\Support\CurrentWorkspace;
use App\Support\Installation;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CurrentWorkspace::class);
        $this->app->scoped(Settings::class);

        // Before setup there is no APP_KEY. A temporary private key signs the
        // installer session only; setup writes the real key.
        if (empty(config('app.key')) && ! Installation::flagExists() && ! $this->app->runningInConsole()) {
            config(['app.key' => Installation::temporaryKey()]);
        }
    }

    public function boot(): void
    {
        Password::defaults(fn () => Password::min(12)->max(1024));

        if ($this->app->environment('production') && Installation::hasRealKey()) {
            URL::useOrigin(config('app.url'));
            URL::forceHttps(str_starts_with((string) config('app.url'), 'https://'));
        }

        if ($this->app->environment('production') && in_array(config('mail.default'), ['log', 'array'], true)) {
            config(['mail.default' => 'unconfigured']);
        }

        Mail::extend('unconfigured', fn () => throw new TransportException('Configure SMTP before sending mail.'));

        RateLimiter::for('installer', fn (Request $request) => [
            Limit::perMinute(5)->by('installer|'.$request->ip()),
            Limit::perMinute(60)->by('installer|global'),
        ]);
        RateLimiter::for('booking-read', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('booking-create', function (Request $request) {
            $email = $request->input('email');
            $limits = [Limit::perMinute(10)->by('ip:'.$request->ip())];
            if (is_string($email) && strlen($email) <= 254) {
                $limits[] = Limit::perHour(20)->by('recipient:'.hash('sha256', strtolower(trim($email))));
            }

            return $limits;
        });
        RateLimiter::for('auth-mail', fn (Request $request) => Limit::perMinute(6)->by('auth-mail|'.($request->user()?->getKey() ?: $request->ip())));
        RateLimiter::for('invitations', fn (Request $request) => Limit::perMinute(10)->by('invitations|'.$request->ip()));

        Livewire::addPersistentMiddleware([ResolveWorkspace::class]);
    }
}
