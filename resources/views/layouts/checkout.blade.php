<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Complete Payment - ' . config('app.name'))</title>

    <!-- Favicons -->
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('fluxfitness-icon.png') }}">

    <!-- Fonts: Bricolage Grotesque display, Figtree body/UI -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400..800&family=Figtree:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />

    <!-- Razorpay Checkout SDK -->
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>

    @vite(['resources/css/app.css'])

    @stack('head')
</head>

<body class="bg-background text-on-surface font-body antialiased caret-primary selection:bg-primary-container selection:text-on-primary-container min-h-screen overflow-x-hidden">
    <!-- Loading / Success Overlay -->
    <div id="loading-overlay" role="status" aria-live="polite"
        class="hidden fixed inset-0 bg-primary/65 backdrop-blur-sm z-50 flex items-center justify-center p-4">
        <div class="bg-surface rounded-3xl p-8 max-w-md w-full border border-outline shadow-2xl text-center">
            <div class="mx-auto w-16 h-16 bg-primary-container rounded-2xl flex items-center justify-center mb-5">
                <span class="material-symbols-outlined filled text-on-primary-container text-3xl" aria-hidden="true">check_circle</span>
            </div>

            <h2 class="font-headline font-extrabold text-2xl text-primary tracking-tight mb-2">
                @yield('success-title', 'Payment Successful!')
            </h2>
            <p class="text-sm text-on-surface-variant mb-6">
                @yield('success-message', 'Your payment has been processed successfully')
            </p>

            <div class="inline-flex items-center justify-center gap-2 text-xs font-medium text-on-surface-variant">
                <svg class="w-4 h-4 animate-spin text-primary" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
                <span>@yield('redirect-message', 'Redirecting...')</span>
            </div>
        </div>
    </div>

    <!-- Main Checkout Shell -->
    <div class="relative z-10 min-h-screen flex flex-col items-center justify-center px-4 py-8 sm:px-6 sm:py-12">
        @yield('content')
    </div>

    @stack('scripts')
</body>

</html>
