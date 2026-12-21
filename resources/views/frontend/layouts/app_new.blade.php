<!DOCTYPE html>
<html lang="en">

<head>
    @php
        $appUrl = config('app.url');
        $appName = config('app.name');
        $contactPhone = config('app.contact_phone');
        $contactEmail = config('app.contact_email');
        $logoUrl = asset('logo.png');
        $seoDescription = $seo['description'] ?? 'FluxFitness - A complete gym management system with membership tracking, workout plans, class scheduling, trainer management, and more.';
    @endphp
    
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Gym Management Software for Indian Gyms | FluxFitness' }}</title>
    <meta name="title" content="{{ $title ?? 'Gym Management Software for Indian Gyms | FluxFitness' }}">
    <meta name="description" content="{{ $seoDescription }}">
    <meta name="keywords" content="{{ $seo['keywords'] ?? 'gym management, fitness software, membership management, workout tracking, class scheduling' }}">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="{{ strtolower(url()->current()) }}">

    <!-- hreflang for international SEO -->
    <link rel="alternate" hreflang="en-in" href="{{ strtolower(url()->current()) }}">
    <link rel="alternate" hreflang="x-default" href="{{ strtolower(url()->current()) }}">

    <!-- Preload critical images for LCP -->
    <link rel="preload" as="image" href="{{ asset('images/banner.webp') }}" fetchpriority="high">

    <!-- Open Graph -->
    <meta property="og:title" content="{{ $title ?? 'Gym Management Software for Indian Gyms | FluxFitness' }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:image" content="{{ asset('images/banner.webp') }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="600">
    <meta property="og:type" content="website">
    <meta property="og:url" content="{{ strtolower(url()->current()) }}">
    <meta property="og:site_name" content="{{ config('app.name') }}">

    <!-- Twitter Card -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $title ?? 'Gym Management Software for Indian Gyms | FluxFitness' }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    <meta name="twitter:image" content="{{ asset('images/banner.webp') }}">
    <meta name="twitter:image:width" content="1200">
    <meta name="twitter:image:height" content="600">

    <!-- JSON-LD Organization Schema -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "Organization",
        "name": "Fluxfitness",
        "url": "{{ $appUrl }}",
        "logo": "{{ $logoUrl }}",
        "description": "{{ $seoDescription }}",
        "contactPoint": {
            "@@type": "ContactPoint",
            "telephone": "{{ $contactPhone }}",
            "contactType": "customer service"
        }
    }
    </script>

    <!-- JSON-LD SoftwareApplication Schema -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "SoftwareApplication",
        "name": "Fluxfitness",
        "applicationCategory": "BusinessApplication",
        "operatingSystem": "Web",
        "description": "All-in-one gym management software for Indian gyms with membership tracking, billing, attendance, WhatsApp notifications and CRM.",
        "offers": {
            "@@type": "Offer",
            "price": "0",
            "priceCurrency": "INR"
        }
    }
    </script>

    <!-- JSON-LD BreadcrumbList Schema -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "BreadcrumbList",
        "itemListElement": [
            {
                "@@type": "ListItem",
                "position": 1,
                "name": "Home",
                "item": "{{ $appUrl }}"
            },
            {
                "@@type": "ListItem",
                "position": 2,
                "name": "Features",
                "item": "{{ $appUrl }}#features"
            },
            {
                "@@type": "ListItem",
                "position": 3,
                "name": "Pricing",
                "item": "{{ $appUrl }}#pricing"
            },
            {
                "@@type": "ListItem",
                "position": 4,
                "name": "Contact",
                "item": "{{ $appUrl }}#contact"
            }
        ]
    }
    </script>

    <!-- JSON-LD LocalBusiness Schema for India -->
    <script type="application/ld+json">
    {
        "@@context": "https://schema.org",
        "@@type": "LocalBusiness",
        "name": "Fluxfitness",
        "description": "Leading gym management software in India for fitness centers and gyms.",
        "url": "{{ $appUrl }}",
        "telephone": "{{ $contactPhone }}",
        "email": "{{ $contactEmail }}",
        "areaServed": {
            "@@type": "Country",
            "name": "India"
        },
        "serviceType": "Gym Management Software",
        "priceRange": "₹₹"
    }
    </script>

    <!-- Lime on ivory: Bricolage Grotesque display, Figtree body/UI -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400..800&family=Figtree:wght@400;500;600;700;800&display=swap" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet" />

    @stack('meta')

    <!-- Favicons -->
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="alternate icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('fluxfitness-icon.png') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fluxAppearance
</head>

<body class="bg-[#FBFAF6] text-on-surface font-body selection:bg-primary-container selection:text-on-primary-container antialiased relative overflow-x-hidden min-h-screen">
    <!-- Faint paper grain; no glows, no orbs -->
    <div class="fixed inset-0 noise-overlay z-0"></div>

    <!-- Navigation -->
    @include('frontend.layouts.navbar')

    <!-- Main Content -->
    <main class="relative z-10">
        {{ $slot }}
    </main>

    <!-- Footer -->
    @include('frontend.layouts.footer')

    @stack('scripts')
    @fluxScripts
</body>

</html>
