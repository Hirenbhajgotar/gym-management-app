@props([
    'title',
    'gym',
    'consentVersion' => null,
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#fbfaf6">
    <title>{{ $title }} — {{ $gym->name }}</title>

    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=Figtree:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css'])

    <style>
        .consent-font-display {
            font-family: 'Bricolage Grotesque', system-ui, -apple-system, sans-serif;
            text-wrap: balance;
        }
        .consent-font-body {
            font-family: 'Figtree', system-ui, -apple-system, sans-serif;
            caret-color: #16351f;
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
<body class="consent-font-body min-h-dvh bg-[#FBFAF6] text-on-surface antialiased selection:bg-primary-container selection:text-on-primary-container">
    <div class="mx-auto flex min-h-dvh w-full max-w-2xl flex-col justify-between px-4 py-6 sm:px-6 sm:py-10">
        {{-- Top Gym Identity Bar --}}
        <header class="mb-6 flex items-center gap-3 sm:mb-8">
            @if (! empty($gym->logo))
                <img
                    src="{{ Storage::url($gym->logo) }}"
                    alt="{{ $gym->name }} logo"
                    class="h-10 w-10 shrink-0 rounded-xl border border-outline bg-surface object-cover"
                >
            @else
                <div
                    class="consent-font-display flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary text-base font-extrabold text-primary-container"
                    aria-hidden="true"
                >
                    {{ mb_strtoupper(mb_substr($gym->name, 0, 1)) }}
                </div>
            @endif

            <div class="min-w-0">
                <p class="consent-font-display truncate text-base font-bold tracking-tight text-primary">
                    {{ $gym->name }}
                </p>
                <p class="truncate text-xs text-on-surface-variant">
                    Biometric consent
                </p>
            </div>
        </header>

        {{-- Main Content --}}
        <main class="flex-1">
            {{ $slot }}
        </main>

        {{-- Minimal Footer --}}
        <footer class="mt-8 flex flex-wrap items-center justify-between gap-2 border-t border-outline pt-5 text-xs text-on-surface-variant">
            <div class="consent-tabular flex items-center gap-2">
                <span>{{ $gym->name }}</span>
                <span aria-hidden="true">&middot;</span>
                <span>{{ now()->format('Y') }}</span>
            </div>

            @if ($consentVersion !== null)
                <span class="consent-tabular">Policy v{{ $consentVersion }}</span>
            @endif
        </footer>
    </div>
</body>
</html>
