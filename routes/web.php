<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\AppointmentDeskController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BookingSettingsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliveryController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\Operator\OperatorController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\TransferOwnershipController;
use App\Http\Controllers\WorkspaceController;
use App\Http\Controllers\WorkspaceSettingsController;
use Illuminate\Support\Facades\Route;

// Public pages
Route::view('/', 'public.home')->name('home');

Route::get('/book/{site}', [PublicBookingController::class, 'index'])->middleware('throttle:booking-read')->name('booking.services');
Route::get('/book/{site}/{serviceSlug}', [PublicBookingController::class, 'show'])->middleware('throttle:booking-read')->name('booking.show');
Route::post('/book/{site}/{serviceSlug}', [PublicBookingController::class, 'store'])->middleware('throttle:booking-create')->name('booking.store');
Route::get('/manage/appointment', [PublicBookingController::class, 'manage'])->middleware('throttle:booking-read')->name('booking.manage');
Route::get('/manage/appointment/calendar.ics', [PublicBookingController::class, 'calendar'])->middleware('throttle:booking-read')->name('booking.calendar');
Route::post('/manage/appointment', [PublicBookingController::class, 'change'])->middleware('throttle:10,1')->name('booking.change');
Route::get('/manage/{token}', [PublicBookingController::class, 'exchange'])
    ->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:30,1')->name('booking.exchange');

// Installer: closed until a setup secret exists, closed for good after setup.
Route::prefix('install')->name('install.')->group(function () {
    Route::get('/', [InstallController::class, 'show'])->name('show');
    Route::post('/unlock', [InstallController::class, 'unlock'])->middleware('throttle:installer')->name('unlock');
    Route::post('/', [InstallController::class, 'store'])->middleware('throttle:installer')->name('store');
});

// Guests
Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:auth-mail')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:auth-mail')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'exchange'])->name('password.reset');
    Route::get('/reset-password', [PasswordResetController::class, 'edit'])->name('password.reset.form');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:auth-mail')->name('password.update');
});

// Invitations: the emailed token is exchanged for the session, then accepted by POST.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:invitations')->name('invitations.show');
Route::get('/invitation', [InvitationController::class, 'accept'])->name('invitations.accept.show');
Route::post('/invitation', [InvitationController::class, 'store'])->middleware(['auth', 'verified', 'throttle:invitations'])->name('invitations.accept');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'show'])->middleware('signed')->name('verification.verify');
    Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:auth-mail'])->name('verification.confirm');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:auth-mail')->name('verification.send');

    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show'])->name('password.confirm');
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store'])->middleware('throttle:auth-mail')->name('password.confirm.store');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');

    Route::get('/workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');
    Route::post('/workspaces/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');

    Route::middleware('operator')->prefix('operator')->name('operator.')->group(function () {
        Route::get('/', [OperatorController::class, 'show'])->name('show');
        Route::put('/', [OperatorController::class, 'update'])->name('update');
        Route::post('/test-mail', [OperatorController::class, 'testMail'])->middleware('throttle:auth-mail')->name('test-mail');
    });

    // Workspace routes resolve {ws} through the user's active membership.
    Route::prefix('w/{ws}')->middleware('workspace')->group(function () {
        Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');
        Route::prefix('bookings/appointments')->name('bookslot.appointments.')->controller(AppointmentDeskController::class)->group(function () {
            Route::get('/new', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:30,1')->name('store');
            Route::get('/{appointment}', 'show')->whereNumber('appointment')->name('show');
            Route::patch('/{appointment}', 'update')->whereNumber('appointment')->middleware('throttle:30,1')->name('update');
        });
        Route::prefix('bookings')->name('bookslot.')->controller(BookingSettingsController::class)->group(function () {
            Route::get('/', 'index')->name('dashboard');
            Route::post('/staff', 'createStaff')->name('staff.store');
            Route::post('/services', 'createService')->name('services.store');
            Route::get('/services/{service}/edit', 'editService')->whereNumber('service')->name('services.edit');
            Route::put('/services/{service}', 'updateService')->whereNumber('service')->name('services.update');
            Route::patch('/services/{service}', 'serviceVisibility')->whereNumber('service')->name('services.visibility');
            Route::put('/staff/{staff}/hours', 'availability')->whereNumber('staff')->name('hours');
            Route::post('/staff/{staff}/closures', 'closeDate')->whereNumber('staff')->name('closures.store');
            Route::post('/staff/{staff}/time-blocks', 'blockTime')->whereNumber('staff')->name('time-blocks.store');
            Route::delete('/staff/{staff}/time-blocks/{block}', 'unblockTime')->whereNumber(['staff', 'block'])->name('time-blocks.destroy');
            Route::delete('/staff/{staff}/closures/{closure}', 'openDate')->whereNumber(['staff', 'closure'])->name('closures.destroy');
        });
        Route::get('/members', MembersController::class)->name('workspaces.members');
        Route::get('/settings', WorkspaceSettingsController::class)->name('workspaces.settings');
        Route::post('/transfer', TransferOwnershipController::class)->middleware('recent.password')->name('workspaces.transfer');
        Route::delete('/', [WorkspaceController::class, 'destroy'])->middleware('recent.password')->name('workspaces.destroy');

        Route::get('/files', [AttachmentController::class, 'index'])->name('files.index');
        Route::post('/files', [AttachmentController::class, 'store'])->name('files.store');
        Route::get('/files/{attachment}', [AttachmentController::class, 'download'])->whereNumber('attachment')->name('files.download');
        Route::delete('/files/{attachment}', [AttachmentController::class, 'destroy'])->whereNumber('attachment')->name('files.destroy');

        Route::get('/activity', [ActivityController::class, 'index'])->name('activity.index');
        Route::get('/activity/export', [ActivityController::class, 'export'])->name('activity.export');

        Route::post('/deliveries/{delivery}/retry', [DeliveryController::class, 'retry'])->whereNumber('delivery')->name('deliveries.retry');
    });
});
