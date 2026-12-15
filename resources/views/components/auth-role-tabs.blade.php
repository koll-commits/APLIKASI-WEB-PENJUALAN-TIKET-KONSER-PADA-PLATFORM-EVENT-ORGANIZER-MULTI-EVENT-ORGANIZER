@props(['active' => 'attendee', 'attendeeUrl', 'organizerUrl'])

@php
    $base = 'flex items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold transition';
    $on = 'border-[#16388A] bg-[#2557D6]/10 text-[#16388A]';
    $off = 'border-zinc-200 bg-white text-zinc-500 hover:bg-zinc-50';
@endphp

{{-- Pilihan jenis akun: Attendee (pelanggan) atau Organizer (EO / tenant). Dipakai di halaman daftar dan masuk. --}}
<div class="mt-5 grid w-full grid-cols-2 gap-2" role="tablist" aria-label="Jenis akun">
    <a href="{{ $attendeeUrl }}" role="tab" data-test="tab-attendee"
       aria-selected="{{ $active === 'attendee' ? 'true' : 'false' }}"
       class="{{ $base }} {{ $active === 'attendee' ? $on : $off }}">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
        </svg>
        Attendee
    </a>
    <a href="{{ $organizerUrl }}" role="tab" data-test="tab-organizer"
       aria-selected="{{ $active === 'organizer' ? 'true' : 'false' }}"
       class="{{ $base }} {{ $active === 'organizer' ? $on : $off }}">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21" />
        </svg>
        Organizer
    </a>
</div>
