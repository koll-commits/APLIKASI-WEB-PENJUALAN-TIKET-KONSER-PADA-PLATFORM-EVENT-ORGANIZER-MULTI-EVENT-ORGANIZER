<?php

use App\Models\CustomerSession;
use App\Models\Event;
use App\Modules\Ordering\Services\ResolveCustomerSession;
use App\Support\Tokens\OpaqueToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request, string $event) {
    $eventModel = Event::query()->where('slug', $event)->first();

    if ($eventModel !== null) {
        $resolver = app(ResolveCustomerSession::class);
        $session = $resolver->current($request);

        // Jika belum ada sesi aktif untuk event ini, buat otomatis + simpan cookie
        if ($session === null || $session->event_id !== $eventModel->id) {
            $token = OpaqueToken::issue(32);
            $session = new CustomerSession;
            $session->forceFill([
                'event_id' => $eventModel->id,
                'event_seat_id' => null,
                'session_token_hash' => $token['hash'],
                'status' => 'active',
                'expires_at' => now()->addHours(4),
            ])->save();

            Cookie::queue(
                ResolveCustomerSession::COOKIE_NAME,
                $token['plain'],
                240, // 4 jam (menit)
                '/',
                null,
                false,
                true, // HttpOnly
            );
        }
    }

    return view('customer.home', ['event' => $event]);
})->name('home');