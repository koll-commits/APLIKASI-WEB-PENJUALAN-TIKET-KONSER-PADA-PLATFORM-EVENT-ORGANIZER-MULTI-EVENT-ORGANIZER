<?php

use App\Http\Controllers\DashboardRedirectController;
use App\Http\Controllers\EoRegistrationController;
use App\Models\Event;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    $events = Event::query()
        ->whereIn('status', ['active', 'published'])
        ->with(['tenant:id,display_name,slug'])
        ->withCount(['tenants' => fn ($q) => $q->where('status', 'active')])
        ->latest('id')
        ->get();

    return view('welcome', compact('events'));
})->name('home');

Route::get('/eo/register', [EoRegistrationController::class, 'create'])->name('eo.register');
Route::post('/eo/register', [EoRegistrationController::class, 'store'])->name('eo.register.store');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardRedirectController::class)->name('dashboard');
    Route::get('/eo/status', [EoRegistrationController::class, 'status'])->name('eo.status');
});

require __DIR__.'/settings.php';
