<?php

use App\Models\Event;
use Illuminate\Support\Facades\Route;

/**
 * Konteks PELANGGAN (publik, anonim). Prefix: event/{event}, name: customer.*
 * Grup didefinisikan tunggal di PortalRoutes::customer(); route fitur ditambahkan oleh modul
 * di app/Modules/{Modul}/routes/customer.php.
 *
 * Halaman detail event: info lengkap + poster, lalu daftar tiket penyelenggara (komponen katalog, mode tiket saja).
 * Hanya event berstatus Terbit/Aktif yang bisa dilihat; selain itu tampil "Event tidak ditemukan".
 */
Route::get('/', function (string $event) {
    $eventModel = Event::query()
        ->where('slug', $event)
        ->whereIn('status', ['active', 'published'])
        ->with(['tenant:id,display_name,slug'])
        ->first();

    return view('customer.home', [
        'event' => $event,
        'eventModel' => $eventModel,
    ]);
})->name('home');
