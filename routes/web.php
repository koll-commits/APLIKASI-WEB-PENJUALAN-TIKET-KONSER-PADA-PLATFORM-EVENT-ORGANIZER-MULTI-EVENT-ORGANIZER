<?php

use App\Http\Controllers\DashboardRedirectController;
use App\Http\Controllers\EoRegistrationController;
use App\Models\Event;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $events = Event::query()
        ->whereIn('status', ['active', 'published'])
        ->with(['tenant:id,display_name,slug'])
        ->latest('id')
        ->limit(3)
        ->get();

    return view('welcome', compact('events'));
})->name('home');

Route::get('/events', function (Request $request) {
    $search = trim((string) $request->query('q', ''));

    $events = Event::query()
        ->whereIn('status', ['active', 'published'])
        ->when($search !== '', function ($query) use ($search): void {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%")
                    ->orWhere('venue', 'like', "%{$search}%");
            });
        })
        ->with(['tenant:id,display_name,slug'])
        ->latest('id')
        ->get();

    return view('events.index', compact('events', 'search'));
})->name('events.index');

Route::get('/eo/register', [EoRegistrationController::class, 'create'])->name('eo.register');
Route::post('/eo/register', [EoRegistrationController::class, 'store'])->name('eo.register.store');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardRedirectController::class)->name('dashboard');
    Route::get('/eo/status', [EoRegistrationController::class, 'status'])->name('eo.status');
});

// Verifikasi email via signed URL (bisa diklik dari HP tanpa harus login di HP)
Route::get('/email/verify/{id}/{hash}', function (Request $request, string $id, string $hash) {
    $user = User::findOrFail($id);

    if (! hash_equals($hash, sha1($user->getEmailForVerification()))) {
        abort(403, 'Tautan verifikasi tidak valid.');
    }

    if (! $user->hasVerifiedEmail()) {
        $user->markEmailAsVerified();
        event(new Verified($user));
    }

    if ($request->user() && (string) $request->user()->getKey() === (string) $user->getKey()) {
        // Sama seperti bawaan Fortify: ?verified=1 agar EmailVerificationTest tetap lulus.
        return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
    }

    return view('pages.auth.verify-success', ['email' => $user->email]);
})->middleware(['signed', 'throttle:6,1'])->name('verification.verify');

// Endpoint polling untuk mengecek status verifikasi dari layar laptop/PC
Route::get('/email/verification-status', function (Request $request) {
    return response()->json([
        'verified' => (bool) $request->user()?->hasVerifiedEmail(),
    ]);
})->middleware('auth')->name('verification.status');

require __DIR__.'/settings.php';
