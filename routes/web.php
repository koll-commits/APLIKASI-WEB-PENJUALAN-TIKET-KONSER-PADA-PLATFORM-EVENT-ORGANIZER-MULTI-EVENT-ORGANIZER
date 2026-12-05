<?php

use App\Http\Controllers\DashboardRedirectController;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $events = \App\Models\Event::query()
        ->whereIn('status', ['active', 'published'])
        ->withCount(['tenants' => fn ($q) => $q->where('status', 'active')])
        ->latest('id')
        ->get();

    return view('welcome', compact('events'));
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardRedirectController::class)->name('dashboard');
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
        return redirect()->intended(route('dashboard'));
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
