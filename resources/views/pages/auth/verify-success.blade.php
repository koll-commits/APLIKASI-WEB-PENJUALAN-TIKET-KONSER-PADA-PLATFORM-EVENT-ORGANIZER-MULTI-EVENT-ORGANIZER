<x-layouts::auth title="Email Terverifikasi">
    <div class="flex flex-col items-center text-center">
        <!-- Logo Tiket StageTIX -->
        <div class="mb-3 flex justify-center text-zinc-800 dark:text-zinc-200">
            <svg class="w-16 h-12" viewBox="0 0 64 40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="2" width="60" height="36" rx="6" />
                <path d="M2 16 A 4 4 0 0 1 2 24" class="fill-white dark:fill-zinc-900" />
                <path d="M62 16 A 4 4 0 0 0 62 24" class="fill-white dark:fill-zinc-900" />
                <line x1="46" y1="2" x2="46" y2="38" stroke-dasharray="3 3" />
            </svg>
        </div>

        <h1 class="text-2xl font-extrabold tracking-tight text-zinc-900 dark:text-zinc-100">
            Stage<span class="font-black">TIX</span>
        </h1>

        <!-- Ikon Centang Hijau -->
        <div class="mt-6 flex h-14 w-14 items-center justify-center rounded-full bg-green-100 text-green-600 dark:bg-green-950/50 dark:text-green-400">
            <svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
            </svg>
        </div>

        <h2 class="mt-4 text-lg font-bold text-zinc-900 dark:text-zinc-100">
            Email Berhasil Diverifikasi!
        </h2>

        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400 leading-relaxed">
            Akun dengan email
            <span class="font-semibold text-zinc-900 dark:text-zinc-200">{{ $email }}</span>
            sudah aktif. Silakan kembali ke layar laptop/PC Anda—halaman akan otomatis berpindah ke Dashboard.
        </p>

        <div class="mt-6 w-full">
            <a
                href="{{ route('dashboard') }}"
                class="block w-full rounded-lg bg-[#0c3248] px-6 py-2.5 text-sm font-semibold text-white shadow transition duration-150 hover:bg-[#082232]"
            >
                Buka Dashboard
            </a>
        </div>
    </div>
</x-layouts::auth>
