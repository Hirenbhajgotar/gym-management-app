<footer class="bg-white border-t border-outline pt-14 sm:pt-20 pb-8 sm:pb-10 relative z-10">
    <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-10 lg:gap-8 mb-14">
            <!-- Brand -->
            <div class="lg:col-span-2 space-y-5">
                <a href="{{ route('home') }}" class="group inline-flex items-center gap-2">
                    <span class="material-symbols-outlined filled text-3xl text-primary group-hover:rotate-12 transition-transform duration-300" aria-hidden="true">all_inclusive</span>
                    <span class="font-headline font-extrabold text-xl tracking-tight text-primary">FluxFitness<span class="text-primary-container">.</span></span>
                </a>
                <p class="text-on-surface-variant text-sm sm:text-base leading-relaxed max-w-sm">
                    The modern, high-performance Gym Operating System engineered specifically for Indian fitness clubs, gyms, and studios.
                </p>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-surface-container text-xs font-semibold text-primary">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">verified</span> Made for India
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-surface-container text-xs font-semibold text-primary">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">lock</span> 256-Bit Encrypted
                    </span>
                </div>
            </div>

            <!-- Product -->
            <div>
                <h4 class="font-headline font-bold text-xs uppercase tracking-widest text-primary mb-5">Product</h4>
                <ul class="space-y-3 text-sm text-on-surface-variant">
                    <li><a href="{{ route('home') }}#feature-leads" class="hover:text-primary transition-colors flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">filter_alt</span> Social CRM Leads</a></li>
                    <li><a href="{{ route('home') }}#feature-roles" class="hover:text-primary transition-colors flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">badge</span> Staff &amp; Member Access</a></li>
                    <li><a href="{{ route('home') }}#feature-access" class="hover:text-primary transition-colors flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">how_to_reg</span> Smart Attendance</a></li>
                    <li><a href="{{ route('home') }}#feature-branches" class="hover:text-primary transition-colors flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">store</span> Multi-Branch Chains</a></li>
                    <li><a href="{{ route('home') }}#pricing" class="hover:text-primary transition-colors flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">payments</span> Automated Billing</a></li>
                </ul>
            </div>

            <!-- Solutions -->
            <div>
                <h4 class="font-headline font-bold text-xs uppercase tracking-widest text-primary mb-5">Solutions</h4>
                <ul class="space-y-3 text-sm text-on-surface-variant">
                    <li><a href="{{ route('home') }}#business-types" class="hover:text-primary transition-colors">Single Gyms &amp; Studios</a></li>
                    <li><a href="{{ route('home') }}#business-types" class="hover:text-primary transition-colors">Multi-Location Chains</a></li>
                    <li><a href="{{ route('home') }}#business-types" class="hover:text-primary transition-colors">CrossFit &amp; MMA Centers</a></li>
                    <li><a href="{{ route('home') }}#pricing" class="hover:text-primary transition-colors">Enterprise Gyms</a></li>
                    <li><a href="{{ route('request-demo') }}" class="hover:text-primary transition-colors">Personalized Demo</a></li>
                </ul>
            </div>

            <!-- Company -->
            <div>
                <h4 class="font-headline font-bold text-xs uppercase tracking-widest text-primary mb-5">Company</h4>
                <ul class="space-y-3 text-sm text-on-surface-variant">
                    <li><a href="tel:{{ config('app.contact_phone') }}" class="hover:text-primary transition-colors flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">call</span> {{ config('app.contact_phone') }}</a></li>
                    <li><a href="mailto:{{ config('app.contact_email') }}" class="hover:text-primary transition-colors flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">mail</span> {{ config('app.contact_email') }}</a></li>
                    <li><a href="{{ route('cms.page', 'privacy-policy') }}" class="hover:text-primary transition-colors">Privacy Policy</a></li>
                    <li><a href="{{ route('cms.page', 'terms-of-service') }}" class="hover:text-primary transition-colors">Terms of Service</a></li>
                </ul>
            </div>
        </div>

        <div class="border-t border-outline pt-7 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-on-surface-variant">
            <p>&copy; {{ date('Y') }} {{ config('app.name') }}. All rights reserved.</p>
            <p class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full bg-primary-container" aria-hidden="true"></span> Engineered for Indian Fitness Entrepreneurs</p>
        </div>
    </div>
</footer>

<!-- Scroll to top -->
<button id="scrollTop" aria-label="Scroll to top"
    class="cursor-pointer fixed bottom-5 right-5 sm:bottom-7 sm:right-7 w-11 h-11 sm:w-12 sm:h-12 bg-primary-container text-on-primary-container rounded-full flex items-center justify-center opacity-0 transition-all duration-300 hover:scale-110 hover:bg-primary-fixed-dim z-50">
    <span class="material-symbols-outlined text-xl sm:text-2xl" aria-hidden="true">arrow_upward</span>
</button>

<script defer>
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            const targetId = this.getAttribute('href');
            if (targetId === '#') return;
            const target = document.querySelector(targetId);
            if (target) {
                e.preventDefault();
                target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });

    const scrollTopButton = document.getElementById('scrollTop');
    if (scrollTopButton) {
        window.addEventListener('scroll', () => {
            if (window.pageYOffset > 300) {
                scrollTopButton.style.opacity = '1';
                scrollTopButton.style.pointerEvents = 'auto';
            } else {
                scrollTopButton.style.opacity = '0';
                scrollTopButton.style.pointerEvents = 'none';
            }
        });
        scrollTopButton.addEventListener('click', () => {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        });
    }
</script>
