@props([
    'title',
    'gym',
    'consentVersion' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0e0e0e" id="consent-theme-color">
    <title>{{ $title }} — {{ $gym->name }}</title>

    <script>
        (function () {
            try {
                var stored = localStorage.getItem('biometric-consent-theme');
                var prefersLight = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches;
                var isDark = stored ? stored === 'dark' : !prefersLight;
                document.documentElement.classList.toggle('dark', isDark);
                var meta = document.getElementById('consent-theme-color');
                if (meta) {
                    meta.setAttribute('content', isDark ? '#0e0e0e' : '#f6f7f4');
                }
            } catch (e) {}
        })();
    </script>

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Lexend:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css'])

    <style>
        :root {
            color-scheme: light;
        }
        html.dark {
            color-scheme: dark;
        }
        html {
            scrollbar-color: #cbd5e1 #f6f7f4;
            scrollbar-width: thin;
        }
        html.dark {
            scrollbar-color: #2f2f2c #0e0e0e;
        }
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        ::-webkit-scrollbar-track {
            background: #f6f7f4;
        }
        html.dark ::-webkit-scrollbar-track {
            background: #0e0e0e;
        }
        ::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 9999px;
            border: 2px solid #f6f7f4;
        }
        html.dark ::-webkit-scrollbar-thumb {
            background: #2b2b28;
            border-color: #0e0e0e;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        html.dark ::-webkit-scrollbar-thumb:hover {
            background: #3f3f3b;
        }
        .consent-font-display {
            font-family: 'Lexend', system-ui, -apple-system, sans-serif;
            text-wrap: balance;
        }
        .consent-font-body {
            font-family: 'Manrope', system-ui, -apple-system, sans-serif;
            caret-color: #4a5e00;
        }
        html.dark .consent-font-body {
            caret-color: #cafd00;
        }
        .consent-tabular {
            font-variant-numeric: tabular-nums;
        }
        .consent-tonal-wash {
            background: radial-gradient(75% 100% at 50% 0%, rgba(202, 253, 0, 0.16) 0%, rgba(246, 247, 244, 0) 100%);
        }
        html.dark .consent-tonal-wash {
            background: radial-gradient(75% 100% at 50% 0%, rgba(202, 253, 0, 0.055) 0%, rgba(14, 14, 14, 0) 100%);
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
<body class="consent-font-body min-h-dvh bg-[#f6f7f4] text-[#171715] antialiased transition-colors duration-200 selection:bg-[#cafd00] selection:text-[#141a00] dark:bg-[#0e0e0e] dark:text-[#f3f3f1]">
    {{-- Subtle top tonal wash (non-decorative structural depth) --}}
    <div
        class="consent-tonal-wash pointer-events-none fixed inset-x-0 top-0 h-72"
        aria-hidden="true"
    ></div>

    <div class="relative z-10 mx-auto flex min-h-dvh w-full max-w-2xl flex-col justify-between px-4 py-6 sm:px-6 sm:py-10">
        {{-- Top Gym Identity Bar --}}
        <header class="mb-6 flex items-center justify-between gap-3 rounded-2xl border border-black/[0.08] bg-white px-4 py-3 shadow-[0_12px_32px_-18px_rgba(15,23,42,0.16)] sm:mb-7 sm:gap-4 sm:px-5 dark:border-white/[0.08] dark:bg-[#141414] dark:shadow-[0_12px_32px_-16px_rgba(0,0,0,0.8)]">
            <div class="flex min-w-0 items-center gap-3">
                @if (! empty($gym->logo))
                    <img
                        src="{{ Storage::url($gym->logo) }}"
                        alt="{{ $gym->name }} logo"
                        class="h-10 w-10 shrink-0 rounded-xl border border-black/10 bg-[#f1f2ee] object-cover dark:border-white/10 dark:bg-[#1d1d1b]"
                    >
                @else
                    <div
                        class="consent-font-display flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-[#84a600]/40 bg-[#cafd00]/30 text-base font-bold text-[#364700] dark:border-[#cafd00]/30 dark:bg-[#cafd00]/10 dark:text-[#cafd00]"
                        aria-hidden="true"
                    >
                        {{ mb_strtoupper(mb_substr($gym->name, 0, 1)) }}
                    </div>
                @endif

                <div class="min-w-0">
                    <p class="consent-font-display truncate text-sm font-semibold tracking-[-0.01em] text-[#141412] sm:text-base dark:text-white">
                        {{ $gym->name }}
                    </p>
                    <p class="truncate text-xs text-[#595854] dark:text-[#a5a3a0]">
                        Biometric Privacy Portal
                    </p>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                <div class="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-emerald-600/25 bg-emerald-50 px-2.5 py-1 text-xs font-medium text-emerald-700 dark:border-emerald-400/20 dark:bg-emerald-400/[0.08] dark:text-emerald-300">
                    <x-phosphor-lock-key class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span class="hidden sm:inline">Encrypted &amp; Signed</span>
                    <span class="sm:hidden">Verified</span>
                </div>

                <button
                    type="button"
                    id="biometric-theme-toggle"
                    aria-label="Switch to light theme"
                    title="Switch to light theme"
                    class="inline-flex h-11 w-11 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-black/[0.09] bg-[#f6f7f4] text-[#3a3a36] transition-colors duration-150 hover:border-black/20 hover:bg-[#eceee8] hover:text-[#141412] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4a5e00] focus-visible:ring-offset-2 focus-visible:ring-offset-white dark:border-white/10 dark:bg-[#1c1c1a] dark:text-[#d4d2ce] dark:hover:border-white/25 dark:hover:bg-[#252522] dark:hover:text-white dark:focus-visible:ring-[#cafd00] dark:focus-visible:ring-offset-[#141414]"
                >
                    <x-phosphor-sun class="hidden h-5 w-5 dark:block" aria-hidden="true" />
                    <x-phosphor-moon class="block h-5 w-5 dark:hidden" aria-hidden="true" />
                </button>
            </div>
        </header>

        {{-- Main Content --}}
        <main class="flex-1">
            {{ $slot }}
        </main>

        {{-- Footer --}}
        <footer class="mt-8 flex flex-col items-center justify-between gap-2 border-t border-black/[0.08] pt-5 text-center text-xs text-[#595854] sm:flex-row sm:text-left dark:border-white/[0.08] dark:text-[#9e9c99]">
            <div class="consent-tabular flex flex-wrap items-center justify-center gap-x-2 gap-y-1 sm:justify-start">
                @if ($consentVersion !== null)
                    <span class="rounded-md border border-black/10 bg-white px-2 py-0.5 font-medium text-[#3a3a36] dark:border-white/10 dark:bg-white/[0.04] dark:text-[#d4d2ce]">
                        Consent v{{ $consentVersion }}
                    </span>
                    <span aria-hidden="true">&middot;</span>
                @endif
                <span>{{ $gym->name }}</span>
                <span aria-hidden="true">&middot;</span>
                <span>{{ now()->format('Y') }}</span>
            </div>

            <div class="inline-flex items-center gap-1.5 text-[#595854] dark:text-[#9e9c99]">
                <x-phosphor-shield-check class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" aria-hidden="true" />
                <span>Access-controlled data handling</span>
            </div>
        </footer>
    </div>

    <script>
        (function () {
            var toggleBtn = document.getElementById('biometric-theme-toggle');
            var themeColorMeta = document.getElementById('consent-theme-color');

            if (!toggleBtn) {
                return;
            }

            var syncToggleState = function () {
                var isDark = document.documentElement.classList.contains('dark');
                var label = isDark ? 'Switch to light theme' : 'Switch to dark theme';
                toggleBtn.setAttribute('aria-label', label);
                toggleBtn.setAttribute('title', label);
                if (themeColorMeta) {
                    themeColorMeta.setAttribute('content', isDark ? '#0e0e0e' : '#f6f7f4');
                }
            };

            syncToggleState();

            toggleBtn.addEventListener('click', function () {
                var nextIsDark = !document.documentElement.classList.contains('dark');
                document.documentElement.classList.toggle('dark', nextIsDark);
                try {
                    localStorage.setItem('biometric-consent-theme', nextIsDark ? 'dark' : 'light');
                } catch (e) {}
                syncToggleState();
            });
        })();
    </script>
</body>
</html>
