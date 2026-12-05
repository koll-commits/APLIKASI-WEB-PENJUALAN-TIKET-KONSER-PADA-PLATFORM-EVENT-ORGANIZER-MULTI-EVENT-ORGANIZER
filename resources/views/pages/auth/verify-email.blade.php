<x-layouts::auth title="Menunggu Verifikasi Email">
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

        <!-- Ikon Menunggu Verifikasi -->
        <div class="mt-6 flex h-14 w-14 items-center justify-center rounded-full bg-[#0c3248]/10 text-[#0c3248] dark:bg-blue-500/15 dark:text-blue-300">
            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
            </svg>
        </div>

        <h2 class="mt-4 text-lg font-bold text-zinc-900 dark:text-zinc-100">
            Menunggu Verifikasi Email
        </h2>

        <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400 leading-relaxed">
            Kami telah mengirimkan tautan verifikasi ke email
            <span class="font-semibold text-zinc-900 dark:text-zinc-200">{{ auth()->user()?->email }}</span>.
            Silakan periksa kotak masuk Anda dan klik tautan tersebut untuk mengaktifkan akun.
        </p>

        @if (session('status') == 'verification-link-sent')
            <div class="mt-4 w-full rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-xs font-medium text-green-700 dark:border-green-800/60 dark:bg-green-950/40 dark:text-green-400">
                Tautan verifikasi baru telah dikirim ke alamat email Anda.
            </div>
        @endif

        <div class="mt-6 flex w-full flex-col gap-3">
            <form method="POST" action="{{ route('verification.send') }}" class="w-full">
                @csrf
                <button
                    type="submit"
                    class="w-full rounded-lg bg-[#0c3248] px-6 py-2.5 text-sm font-semibold text-white shadow transition duration-150 hover:bg-[#082232] cursor-pointer"
                >
                    Kirim Ulang Email Verifikasi
                </button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="w-full">
                @csrf
                <button
                    type="submit"
                    data-test="logout-button"
                    class="w-full rounded-lg border border-zinc-300 bg-white px-6 py-2.5 text-sm font-medium text-zinc-700 transition duration-150 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700 cursor-pointer"
                >
                    Keluar / Ganti Akun
                </button>
            </form>
        </div>
    </div>

    <script>
        (function () {
            const statusUrl = @json(route('verification.status'));
            const dashboardUrl = @json(route('dashboard'));

            const checkVerification = async () => {
                try {
                    const response = await fetch(statusUrl, {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    });
                    if (!response.ok) return;

                    const data = await response.json();
                    if (data.verified) {
                        window.location.href = dashboardUrl;
                    }
                } catch (e) {
                    // Abaikan gangguan sementara jaringan
                }
            };

            setInterval(checkVerification, 2000);
        })();
    </script>
</x-layouts::auth>
