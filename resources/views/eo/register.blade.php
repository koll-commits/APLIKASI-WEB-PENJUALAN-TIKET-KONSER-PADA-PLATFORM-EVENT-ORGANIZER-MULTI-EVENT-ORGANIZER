<x-layouts::auth title="Daftar Organizer">
    @php
        $inputClass = 'w-full px-3.5 py-2.5 text-sm rounded-lg border border-zinc-300 bg-white text-zinc-900 placeholder-zinc-400 focus:outline-none focus:ring-2 focus:ring-[#2557D6] transition';
        $selectedCategory = old('event_category');
    @endphp

    <div class="flex flex-col items-center">
        <!-- Logo Tiket -->
        <div class="mb-3 flex justify-center text-zinc-800">
            <svg class="w-16 h-12" viewBox="0 0 64 40" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="2" width="60" height="36" rx="6" />
                <path d="M2 16 A 4 4 0 0 1 2 24" fill="#fff" />
                <path d="M62 16 A 4 4 0 0 0 62 24" fill="#fff" />
                <line x1="46" y1="2" x2="46" y2="38" stroke-dasharray="3 3" />
            </svg>
        </div>

        <!-- Nama Brand -->
        <h1 class="text-3xl font-extrabold tracking-tight text-zinc-900">
            Stage<span class="text-zinc-950 font-black">TIX</span>
        </h1>

        <!-- Judul Sambutan -->
        <h2 class="mt-4 text-base font-bold text-zinc-900 text-center">
            Daftar sebagai Organizer
        </h2>
        <p class="mt-1 text-center text-xs text-zinc-500">
            Daftarkan organisasi kamu. Admin akan meninjau pendaftaran dan menentukan event untuk tenant kamu.
        </p>

        <x-auth-role-tabs active="organizer" :attendee-url="route('register')" :organizer-url="route('eo.register')" />

        @if (session('status'))
            <div class="mt-3 text-xs text-center text-green-600 font-medium">
                {{ session('status') }}
            </div>
        @endif

        <!-- Form Pendaftaran Organizer -->
        <form method="POST" action="{{ route('eo.register.store') }}" class="w-full mt-6 flex flex-col gap-3">
            @csrf

            @auth
                <div class="rounded-lg border border-zinc-200 bg-zinc-50 p-3 text-xs text-zinc-700">
                    Mendaftar menggunakan akun aktif: <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }})
                </div>
            @else
                <!-- Nama Lengkap -->
                <div>
                    <input type="text" name="pic_name" id="pic_name" value="{{ old('pic_name') }}" required autofocus
                        autocomplete="name" placeholder="Nama lengkap" class="{{ $inputClass }}" />
                    @error('pic_name')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            @endauth

            <!-- Nama Organisasi -->
            <div>
                <input type="text" name="display_name" id="display_name" value="{{ old('display_name') }}" required
                    autocomplete="organization" placeholder="Nama organisasi / EO" class="{{ $inputClass }}" />
                @error('display_name')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            @guest
                <!-- Email -->
                <div>
                    <input type="email" name="pic_email" id="pic_email" value="{{ old('pic_email') }}" required
                        autocomplete="email" placeholder="Email" class="{{ $inputClass }}" />
                    @error('pic_email')
                        <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Password dan konfirmasi (dengan toggle mata) -->
                @foreach ([['password', 'Kata sandi (min. 8 karakter)'], ['password_confirmation', 'Konfirmasi kata sandi']] as [$field, $placeholder])
                    <div>
                        <div class="relative">
                            <input type="password" name="{{ $field }}" id="{{ $field }}" required autocomplete="new-password"
                                placeholder="{{ $placeholder }}" class="{{ $inputClass }} pr-10" />
                            <button type="button" onclick="togglePassword('{{ $field }}', 'eye-{{ $field }}', 'eye-off-{{ $field }}')"
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-zinc-400 hover:text-zinc-600 focus:outline-none cursor-pointer"
                                tabindex="-1" aria-label="Tampilkan kata sandi">
                                <svg id="eye-{{ $field }}" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                                <svg id="eye-off-{{ $field }}" class="w-5 h-5 hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
                                </svg>
                            </button>
                        </div>
                        @if ($field === 'password')
                            @error('password')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        @endif
                    </div>
                @endforeach
            @endguest

            <!-- Kategori Event (dengan deskripsi tiap pilihan) -->
            <fieldset class="mt-2">
                <legend class="text-xs font-semibold text-zinc-700">Kategori event yang ingin kamu adakan</legend>
                <div class="mt-2 flex flex-col gap-2">
                    @foreach ($categories as $key => $category)
                        <label class="flex cursor-pointer items-start gap-3 rounded-lg border border-zinc-200 p-3 transition has-[:checked]:border-[#16388A] has-[:checked]:bg-[#2557D6]/5">
                            <input type="radio" name="event_category" value="{{ $key }}" @checked($selectedCategory === $key) required
                                class="mt-1 text-[#2557D6] focus:ring-[#2557D6]" />
                            <span>
                                <span class="block text-sm font-semibold text-zinc-900">{{ $category['label'] }}</span>
                                <span class="block text-xs text-zinc-500">{{ $category['description'] }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('event_category')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
                <p class="mt-2 text-[11px] leading-relaxed text-zinc-500">
                    Kategori ini hanya pengajuan. Event untuk tenant kamu ditentukan oleh Admin setelah pendaftaran
                    ditinjau, lalu kamu bisa melengkapi detail eventnya.
                </p>
            </fieldset>

            <!-- Keterangan (opsional) -->
            <div>
                <textarea name="event_description" id="event_description" rows="3"
                    placeholder="Keterangan tambahan tentang rencana event (opsional)"
                    class="{{ $inputClass }}">{{ old('event_description') }}</textarea>
                @error('event_description')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <!-- Data tambahan (opsional): rekening pencairan -->
            <details class="rounded-lg border border-zinc-200 p-3" @if (old('bank_code') || old('account_holder') || old('account_number') || $errors->has('account_number')) open @endif>
                <summary class="cursor-pointer text-xs font-semibold text-zinc-700">Data tambahan (opsional): rekening pencairan</summary>
                <div class="mt-3 flex flex-col gap-3">
                    <input type="text" name="bank_code" value="{{ old('bank_code') }}" placeholder="Bank (mis. BCA, BRI)" class="{{ $inputClass }}" />
                    <input type="text" name="account_holder" value="{{ old('account_holder') }}" placeholder="Nama pemilik rekening" class="{{ $inputClass }}" />
                    <input type="text" name="account_number" value="{{ old('account_number') }}" inputmode="numeric" placeholder="Nomor rekening" class="{{ $inputClass }}" />
                    @error('account_number')
                        <p class="text-xs text-red-600">{{ $message }}</p>
                    @enderror
                </div>
            </details>

            <!-- Tombol Submit Navy -->
            <div class="flex justify-center mt-3">
                <button type="submit" data-test="register-organizer-button"
                    class="px-8 py-2.5 rounded-lg bg-[#2557D6] hover:bg-[#16388A] text-white text-sm font-semibold transition duration-150 shadow cursor-pointer">
                    Daftar Sebagai Organizer
                </button>
            </div>

            <!-- Link Kembali ke Login -->
            <p class="text-xs text-center text-zinc-500 mt-4">
                Sudah punya akun?
                <a href="{{ route('login', ['as' => 'organizer']) }}" class="text-[#16388A] font-semibold hover:underline">
                    Masuk
                </a>
            </p>
        </form>
    </div>

    <!-- Hilangkan tombol mata bawaan browser agar tidak bertumpuk -->
    <style>
        input::-ms-reveal,
        input::-ms-clear {
            display: none;
        }
    </style>

    <!-- Script Toggle Show/Hide Password -->
    <script>
        function togglePassword(inputId, openIconId, closeIconId) {
            const input = document.getElementById(inputId);
            const openIcon = document.getElementById(openIconId);
            const closeIcon = document.getElementById(closeIconId);

            if (input.type === 'password') {
                input.type = 'text';
                openIcon.classList.add('hidden');
                closeIcon.classList.remove('hidden');
            } else {
                input.type = 'password';
                openIcon.classList.remove('hidden');
                closeIcon.classList.add('hidden');
            }
        }
    </script>
</x-layouts::auth>
