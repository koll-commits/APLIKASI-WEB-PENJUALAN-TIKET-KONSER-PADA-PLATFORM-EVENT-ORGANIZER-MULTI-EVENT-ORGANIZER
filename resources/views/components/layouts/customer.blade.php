@props(['title' => 'Pelanggan'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen bg-[#F5F7FB] text-zinc-900">
    <div class="flex min-h-screen w-full flex-col">
        <header class="sticky top-0 z-20 bg-[#16388A] text-white shadow-sm">
            <div class="mx-auto flex h-16 w-full max-w-3xl items-center justify-between gap-3 px-4 sm:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-2">
                        <span class="flex size-8 items-center justify-center rounded-lg border border-white/25 bg-white/10">
                            <svg class="size-4 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z" />
                            </svg>
                        </span>
                        <span class="text-base font-extrabold tracking-tight">StageTix</span>
                    </a>
                    <span class="text-white/40" aria-hidden="true">/</span>
                    <span class="truncate text-sm font-semibold text-white/95">{{ $title }}</span>
                </div>
                @isset($headerRight)<div class="ms-auto shrink-0">{{ $headerRight }}</div>@endisset
            </div>
        </header>
        <main class="mx-auto w-full max-w-3xl flex-1 p-4 sm:p-6">{{ $slot }}</main>
        <footer class="border-t border-zinc-200 bg-white p-4 text-center text-xs text-zinc-500">
            &copy; {{ date('Y') }} {{ config('app.name') }}
        </footer>
    </div>
    @fluxScripts
</body>
</html>
