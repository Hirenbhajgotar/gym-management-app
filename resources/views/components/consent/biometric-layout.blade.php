@props([
    'title',
    'gym',
    'consentVersion' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark" style="color-scheme: dark;">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0e0e0e">
    <title>{{ $title }} — {{ $gym->name }}</title>

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css'])

    <style>
        :root {
            color-scheme: dark;
        }
        html {
            scrollbar-color: #2f2f2c #0e0e0e;
            scrollbar-width: thin;
        }
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        ::-webkit-scrollbar-track {
            background: #0e0e0e;
        }
        ::-webkit-scrollbar-thumb {
            background: #2b2b28;
            border-radius: 9999px;
            border: 2px solid #0e0e0e;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #3f3f3b;
        }
        .consent-font-display {
            font-family: 'Lexend', system-ui, -apple-system, sans-serif;
            text-wrap: balance;
        }
        .consent-font-body {
            font-family: 'Manrope', system-ui, -apple-system, sans-serif;
            caret-color: #cafd00;
        }
        .consent-tabular {
            font-variant-numeric: tabular-nums;
        }
        @keyframes consent-spin {
            to {
                transform: rotate(360deg);
            }
        }
        .consent-spinner {
            animation: consent-spin 0.75s linear infinite;
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
            }
        }
    </style>
</head>
<body class="consent-font-body min-h-dvh bg-[#0e0e0e] text-[#f3f3f1] antialiased selection:bg-[#cafd00] selection:text-[#141a00]">
    {{-- Subtle top tonal wash (non-decorative structural depth) --}}
    <div
        class="pointer-events-none fixed inset-x-0 top-0 h-72"
        style="background: radial-gradient(75% 100% at 50% 0%, rgba(202, 253, 0, 0.055) 0%, rgba(14, 14, 14, 0) 100%);"
        aria-hidden="true"
    ></div>

    <div class="relative z-10 mx-auto flex min-h-dvh w-full max-w-2xl flex-col justify-between px-4 py-6 sm:px-6 sm:py-10">
        {{-- Top Gym Identity Bar --}}
        <header class="mb-6 flex items-center justify-between gap-4 rounded-2xl border border-white/[0.08] bg-[#141414] px-4 py-3 shadow-[0_12px_32px_-16px_rgba(0,0,0,0.8)] sm:mb-7 sm:px-5">
            <div class="flex min-w-0 items-center gap-3">
                @if (! empty($gym->logo))
                    <img
                        src="{{ Storage::url($gym->logo) }}"
                        alt="{{ $gym->name }} logo"
                        class="h-10 w-10 shrink-0 rounded-xl border border-white/10 bg-[#1d1d1b] object-cover"
                    >
                @else
                    <div
                        class="consent-font-display flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[#cafd00]/30 bg-[#cafd00]/10 text-base font-bold text-[#cafd00]"
                        aria-hidden="true"
                    >
                        {{ mb_strtoupper(mb_substr($gym->name, 0, 1)) }}
                    </div>
                @endif

                <div class="min-w-0">
                    <p class="consent-font-display truncate text-sm font-semibold tracking-[-0.01em] text-white sm:text-base">
                        {{ $gym->name }}
                    </p>
                    <p class="truncate text-xs text-[#a5a3a0]">
                        Biometric Privacy Portal
                    </p>
                </div>
            </div>

            <div class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-emerald-400/20 bg-emerald-400/[0.08] px-2.5 py-1 text-xs font-medium text-emerald-300">
                <x-phosphor-lock-key class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                <span class="hidden sm:inline">Encrypted &amp; Signed</span>
                <span class="sm:hidden">Verified</span>
            </div>
        </header>

        {{-- Main Content --}}
        <main class="flex-1">
            {{ $slot }}
        </main>

        {{-- Footer --}}
        <footer class="mt-8 flex flex-col items-center justify-between gap-2 border-t border-white/[0.08] pt-5 text-center text-xs text-[#9e9c99] sm:flex-row sm:text-left">
            <div class="consent-tabular flex flex-wrap items-center justify-center gap-x-2 gap-y-1 sm:justify-start">
                @if ($consentVersion !== null)
                    <span class="rounded-md border border-white/10 bg-white/[0.04] px-2 py-0.5 font-medium text-[#d4d2ce]">
                        Consent v{{ $consentVersion }}
                    </span>
                    <span aria-hidden="true">&middot;</span>
                @endif
                <span>{{ $gym->name }}</span>
                <span aria-hidden="true">&middot;</span>
                <span>{{ now()->format('Y') }}</span>
            </div>

            <div class="inline-flex items-center gap-1.5 text-[#9e9c99]">
                <x-phosphor-shield-check class="h-3.5 w-3.5 text-emerald-400" aria-hidden="true" />
                <span>Access-controlled data handling</span>
            </div>
        </footer>
    </div>
</body>
</html>
