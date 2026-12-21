<nav x-data="{ mobileMenuOpen: false, scrolled: false }"
    @scroll.window.passive="scrolled = window.scrollY > 20"
    @keydown.escape.window="mobileMenuOpen = false"
    :class="scrolled ? 'bg-[#FBFAF6]/95 border-b border-outline py-3 shadow-[0_10px_30px_-22px_rgba(22,53,31,0.45)]' : 'bg-[#FBFAF6]/90 border-b border-transparent py-4 lg:py-5'"
    class="fixed top-0 w-full z-50 transition-all duration-300">
    <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
        <div class="flex justify-between items-center gap-4">
            <!-- Brand -->
            <a href="{{ route('home') }}" class="group flex items-center gap-2 shrink-0">
                <span class="material-symbols-outlined filled text-2xl sm:text-3xl text-primary group-hover:rotate-12 transition-transform duration-300" aria-hidden="true">all_inclusive</span>
                <span class="font-headline font-extrabold text-lg sm:text-xl lg:text-2xl tracking-tight text-primary">FluxFitness<span class="text-primary-container">.</span></span>
            </a>

            <!-- Desktop links -->
            <div class="hidden md:flex items-center gap-0.5 lg:gap-1 bg-white/85 border border-outline rounded-full px-2.5 py-1.5">
                <a href="{{ route('home') }}" class="px-3.5 py-1.5 rounded-full text-sm font-semibold text-primary hover:bg-surface-container transition-colors duration-200">Home</a>
                <a href="{{ route('home') }}#features" class="px-3.5 py-1.5 rounded-full text-sm font-medium text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors duration-200">Features</a>
                <a href="{{ route('home') }}#solutions" class="px-3.5 py-1.5 rounded-full text-sm font-medium text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors duration-200">Solutions</a>
                <a href="{{ route('home') }}#pricing" class="px-3.5 py-1.5 rounded-full text-sm font-medium text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors duration-200">Pricing</a>
                <a href="{{ route('home') }}#faq" class="px-3.5 py-1.5 rounded-full text-sm font-medium text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors duration-200">FAQ</a>
                <a href="{{ route('home') }}#contact" class="px-3.5 py-1.5 rounded-full text-sm font-medium text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors duration-200">Contact</a>
            </div>

            <!-- Desktop actions -->
            <div class="hidden md:flex items-center gap-2.5 shrink-0">
                @auth
                    <a href="{{ route('profile') }}" class="px-4 py-2 bg-white border border-outline rounded-full text-primary text-sm font-semibold flex items-center gap-2 hover:border-primary transition-colors">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">account_circle</span> Profile
                    </a>
                @endauth
                @guest
                    <a href="{{ route('login') }}" class="px-3 py-2 text-on-surface hover:text-primary text-sm font-semibold transition-colors">Log In</a>
                    <a href="{{ route('gym.register') }}" class="px-5 py-2.5 bg-primary-container text-on-primary-container font-headline font-bold text-sm rounded-full hover:bg-primary-fixed-dim active:scale-[0.98] transition-all uppercase tracking-wide flex items-center gap-2">
                        <span>Free Trial</span><span class="material-symbols-outlined text-base" aria-hidden="true">arrow_forward</span>
                    </a>
                    <a href="{{ route('request-demo') }}" class="px-4 py-2.5 bg-white text-primary border border-outline rounded-full font-headline font-semibold text-sm hover:border-primary transition-all">Demo</a>
                @endguest
            </div>

            <!-- Mobile toggle -->
            <div class="md:hidden flex items-center">
                <button @click="mobileMenuOpen = !mobileMenuOpen" :aria-expanded="String(mobileMenuOpen)" type="button" class="text-primary bg-white border border-outline rounded-full p-2.5 transition-colors" aria-label="Toggle menu">
                    <span class="material-symbols-outlined text-2xl" x-show="!mobileMenuOpen" aria-hidden="true">menu</span>
                    <span class="material-symbols-outlined text-2xl" x-show="mobileMenuOpen" x-cloak aria-hidden="true">close</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Mobile dropdown -->
    <div x-show="mobileMenuOpen"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-2"
         x-cloak
         class="md:hidden bg-[#FBFAF6]/98 border-b border-outline absolute w-full left-0 top-full shadow-[0_20px_40px_-28px_rgba(22,53,31,0.5)]">
        <div class="px-6 py-6 space-y-5">
            <div class="flex flex-col space-y-1">
                <a @click="mobileMenuOpen = false" href="{{ route('home') }}" class="text-base text-primary font-semibold py-2">Home</a>
                <a @click="mobileMenuOpen = false" href="{{ route('home') }}#features" class="text-base text-on-surface-variant hover:text-primary font-medium py-2">Features</a>
                <a @click="mobileMenuOpen = false" href="{{ route('home') }}#solutions" class="text-base text-on-surface-variant hover:text-primary font-medium py-2">Solutions</a>
                <a @click="mobileMenuOpen = false" href="{{ route('home') }}#pricing" class="text-base text-on-surface-variant hover:text-primary font-medium py-2">Pricing</a>
                <a @click="mobileMenuOpen = false" href="{{ route('home') }}#faq" class="text-base text-on-surface-variant hover:text-primary font-medium py-2">FAQ</a>
                <a @click="mobileMenuOpen = false" href="{{ route('home') }}#contact" class="text-base text-on-surface-variant hover:text-primary font-medium py-2">Contact</a>
            </div>
            <div class="border-t border-outline pt-5 flex flex-col space-y-3">
                @auth
                    <a href="{{ route('profile') }}" class="block w-full text-center px-4 py-3 bg-white text-primary border border-outline rounded-full font-semibold">Profile</a>
                @endauth
                @guest
                    <a href="{{ route('login') }}" class="block w-full text-center px-4 py-3 bg-white text-on-surface border border-outline rounded-full font-semibold">Log In</a>
                    <a href="{{ route('gym.register') }}" class="block w-full text-center px-6 py-3.5 bg-primary-container text-on-primary-container font-headline font-bold text-base rounded-full uppercase tracking-wide">Start Free Trial</a>
                    <a href="{{ route('request-demo') }}" class="block w-full text-center px-6 py-3 bg-white text-primary border border-outline rounded-full font-semibold">Request a Demo</a>
                @endguest
            </div>
        </div>
    </div>
</nav>
