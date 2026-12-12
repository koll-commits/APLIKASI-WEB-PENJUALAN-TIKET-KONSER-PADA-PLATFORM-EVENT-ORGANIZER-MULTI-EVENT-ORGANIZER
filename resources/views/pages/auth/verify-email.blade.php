<x-layouts::auth title="Verifikasi Email">
    <div class="flex flex-col items-center gap-4 text-center">
        <h1 class="text-3xl font-extrabold tracking-tight text-zinc-900">
            Stage<span class="font-black text-zinc-950">TIX</span>
        </h1>

        <h2 class="text-base font-bold text-zinc-900">Verifikasi Email Kamu</h2>

        @if (session('eo_submitted'))
            <p class="w-full rounded-lg bg-amber-50 p-3 text-xs text-amber-800">
                Data pendaftaran Organizer kamu sudah tersimpan. Verifikasi email terlebih dahulu,
                setelah itu Admin akan meninjau pendaftaranmu.
            </p>
        @endif

        <p class="text-sm text-zinc-600">
            Kami sudah mengirim link verifikasi ke email yang kamu daftarkan.
            Klik link tersebut untuk mengaktifkan akunmu.
        </p>

        @if (session('status') == 'verification-link-sent')
            <p class="text-xs font-medium text-green-600">
                Link verifikasi baru sudah dikirim ke email kamu.
            </p>
        @endif

        <form method="POST" action="{{ route('verification.send') }}" class="w-full">
            @csrf
            <button type="submit"
                class="w-full cursor-pointer rounded-lg bg-[#0c3248] px-8 py-2.5 text-sm font-semibold text-white shadow transition duration-150 hover:bg-[#082232]">
                Kirim Ulang Email Verifikasi
            </button>
        </form>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="cursor-pointer text-xs text-zinc-500 hover:underline" data-test="logout-button">
                Keluar
            </button>
        </form>
    </div>
    <script>
        // Cek status tiap 3 detik: kalau email diverifikasi lewat HP, layar ini otomatis pindah ke dashboard.
        (function () {
            const check = async () => {
                try {
                    const res = await fetch(@js(route('verification.status')), {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin',
                    });
                    const data = await res.json();
                    if (data.verified) {
                        window.location.href = @js(route('dashboard'));
                    }
                } catch (e) { /* abaikan, coba lagi di putaran berikutnya */ }
            };
            setInterval(check, 3000);
        })();
    </script>
</x-layouts::auth>
