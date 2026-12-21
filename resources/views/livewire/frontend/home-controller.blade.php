<div>
    @livewire('toast')

    @php
        $capabilities = [
            'Automated WhatsApp Reminders', 'Biometric & QR Attendance', '1-Click Invoicing & GST',
            'Social Media Lead CRM', 'Multi-Branch Central Sync', 'Role-Based Staff Access',
        ];
        $railFeatures = [
            ['icon' => 'mark_chat_read', 'title' => 'WhatsApp Dues', 'sub' => 'Auto reminders · UPI links'],
            ['icon' => 'fingerprint', 'title' => 'Biometric Gate', 'sub' => 'Contactless check-ins'],
            ['icon' => 'filter_alt', 'title' => 'Lead CRM', 'sub' => 'Meta & Instagram sync'],
            ['icon' => 'receipt_long', 'title' => 'GST Billing', 'sub' => 'One-click invoices'],
            ['icon' => 'store', 'title' => 'Multi-Branch', 'sub' => 'One owner cockpit'],
            ['icon' => 'badge', 'title' => 'Staff Roles', 'sub' => 'Scoped team access'],
        ];
        $journeySteps = [
            ['n' => 1, 'title' => 'Lead capture', 'sub' => 'Meta & WhatsApp sync', 'short' => 'Lead'],
            ['n' => 2, 'title' => 'Biometric gate', 'sub' => 'Instant turnstile check', 'short' => 'Gate'],
            ['n' => 3, 'title' => 'Due reminders', 'sub' => '3-day pre-expiry alert', 'short' => 'Dues'],
            ['n' => 4, 'title' => 'UPI & GST invoice', 'sub' => 'Instant renewal & tax bill', 'short' => 'Invoice'],
        ];
        $featureSteps = [
            ['n' => 1, 'title' => 'WhatsApp dues', 'sub' => 'Automatic due recovery', 'short' => 'Dues'],
            ['n' => 2, 'title' => 'Biometric attendance', 'sub' => 'Contactless check-ins', 'short' => 'Gate'],
            ['n' => 3, 'title' => 'Instagram lead CRM', 'sub' => 'Meta & Instagram sync', 'short' => 'Leads'],
        ];
        $comparisonRows = [
            ['manual' => 'Rohan Mehta · ₹2,499 due', 'manualIcon' => 'pending', 'flux' => 'Rohan Mehta · renewed', 'fluxIcon' => 'check_circle'],
            ['manual' => 'Register checked twice · no payment', 'manualIcon' => 'sync_problem', 'flux' => '₹2,499 via UPI · GST invoice sent', 'fluxIcon' => 'done_all'],
            ['manual' => "Yesterday's lead · uncontacted", 'manualIcon' => 'person_off', 'flux' => '3 reminders queued · 6 PM', 'fluxIcon' => 'schedule_send'],
            ['manual' => 'No live floor count', 'manualIcon' => 'visibility_off', 'flux' => 'Lead · trial booked 5 PM', 'fluxIcon' => 'event_available'],
        ];
    @endphp

    {{-- 1 · Hero — auto-sliding arced feature rail --}}
    <section id="home" class="relative pt-28 sm:pt-32 pb-14 sm:pb-16 overflow-hidden lime-wash">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl relative z-10 text-center">
            <h1 class="font-headline font-extrabold text-[2.75rem] sm:text-6xl lg:text-[5.75rem] leading-[0.95] tracking-[-0.05em] text-on-surface text-balance">
                Run your gym<br class="hidden sm:block" /> <span class="text-primary">on autopilot.</span>
            </h1>
            <p class="mt-7 mx-auto max-w-[62ch] text-on-surface-variant text-base sm:text-lg leading-relaxed">
                Stop losing revenue to expired memberships and manual registers. Automate WhatsApp fee chasers, biometric QR attendance, GST billing, and Meta lead pipelines in one unified platform.
            </p>

            <div class="mt-9 flex flex-col sm:flex-row items-center justify-center gap-3 sm:gap-4">
                <button type="button" wire:click="startFreeTrial" wire:loading.attr="disabled" wire:target="startFreeTrial"
                    class="cursor-pointer inline-flex items-center justify-center gap-2 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-headline font-bold text-sm px-8 py-4 rounded-full transition-colors disabled:opacity-70 disabled:cursor-not-allowed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
                    <span wire:loading.remove wire:target="startFreeTrial">Start 14-day free trial</span>
                    <span wire:loading.flex wire:target="startFreeTrial" class="flex items-center gap-2">
                        <svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                        Starting trial...
                    </span>
                    <span class="material-symbols-outlined text-lg group-hover:translate-x-1 transition-transform" aria-hidden="true">arrow_forward</span>
                </button>

                <x-frontend.modal size="xl" triggerClass="inline-block">
                    <x-slot:trigger>
                        <button type="button" class="inline-flex items-center gap-2 bg-white border border-outline hover:border-primary text-on-surface font-headline font-bold text-sm px-7 py-4 rounded-full transition-colors cursor-pointer group">
                            <span class="material-symbols-outlined text-lg group-hover:scale-110 transition-transform" aria-hidden="true">play_circle</span>
                            Watch live tour
                        </button>
                    </x-slot:trigger>
                    <div class="flex flex-col items-center justify-center space-y-5 py-2">
                        <div class="h-14 w-14 rounded-full bg-primary-container/25 flex items-center justify-center">
                            <span class="material-symbols-outlined text-primary text-3xl" aria-hidden="true">smart_display</span>
                        </div>
                        <h3 class="font-headline font-bold text-xl sm:text-2xl text-on-surface">FluxFitness interactive walkthrough</h3>
                        <p class="text-on-surface-variant text-sm max-w-md mx-auto leading-relaxed">See how automated WhatsApp reminders, biometric check-ins and member due collections work in real time.</p>
                        <div class="w-full aspect-video border border-outline rounded-2xl flex items-center justify-center relative overflow-hidden bg-surface-container">
                            <a href="{{ route('request-demo') }}" class="relative z-10 inline-flex items-center gap-2 bg-primary-container text-on-primary-container px-6 py-3 rounded-full font-headline font-bold text-xs sm:text-sm hover:bg-primary-fixed-dim transition-colors">
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">calendar_month</span> Schedule a live walkthrough
                            </a>
                        </div>
                    </div>
                </x-frontend.modal>
            </div>
            <p class="mt-5 text-[11px] font-semibold uppercase tracking-[0.18em] text-on-surface-variant">All-in-one gym software · Built for Indian gyms</p>

            {{-- Arced rail: duplicated once for a seamless -50% marquee --}}
            <div class="feature-rail relative mt-16 sm:mt-20 w-screen max-w-none left-1/2 -translate-x-1/2 overflow-hidden" aria-label="FluxFitness modules">
                <div class="feature-rail__track flex gap-4 sm:gap-5 w-max px-4 sm:px-6">
                    @foreach (range(1, 2) as $run)
                        @foreach ($railFeatures as $feature)
                            <div class="feature-ticket w-[190px] sm:w-[244px] p-5 sm:p-6 flex-shrink-0 text-left">
                                <span class="w-11 h-11 rounded-2xl bg-primary-container/30 text-primary flex items-center justify-center mb-5">
                                    <span class="material-symbols-outlined text-2xl" aria-hidden="true">{{ $feature['icon'] }}</span>
                                </span>
                                <h3 class="font-headline font-bold text-base sm:text-lg text-on-surface">{{ $feature['title'] }}</h3>
                                <p class="mt-1 text-xs text-on-surface-variant">{{ $feature['sub'] }}</p>
                                <span class="mt-5 block w-9 h-1 rounded-full bg-primary-container" aria-hidden="true"></span>
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- 2 · Capability marquee --}}
    <section class="border-y border-outline bg-white py-3.5 overflow-hidden" aria-label="Platform capabilities">
        <div class="marquee__track flex gap-10 w-max px-6">
            @foreach (range(1, 2) as $run)
                @foreach ($capabilities as $capability)
                    <span class="inline-flex items-center gap-3 text-xs sm:text-sm font-semibold uppercase tracking-[0.12em] text-on-surface-variant whitespace-nowrap">
                        <span class="w-2 h-2 rounded-full bg-primary-container" aria-hidden="true"></span>{{ $capability }}
                    </span>
                @endforeach
            @endforeach
        </div>
    </section>

    {{-- 3 · Second hero — live operations command --}}
    <section class="py-16 sm:py-24 bg-[#FBFAF6]">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl grid lg:grid-cols-12 gap-12 lg:gap-16 items-center">
            <div class="lg:col-span-5 space-y-6 reveal">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">
                    See the whole gym. <span class="text-primary">Live.</span>
                </h2>
                <p class="text-on-surface-variant text-sm sm:text-base leading-relaxed max-w-[54ch]">
                    One cockpit for collections, capacity, check-ins and lead follow-ups. No spreadsheets, no end-of-day reconciliation, no guessing which member is about to lapse. The dashboard figures here are illustrative sample data.
                </p>

                <div class="paper-card p-5 sm:p-6" x-data="{ tip: 0 }" x-init="setInterval(() => { if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) tip = (tip + 1) % 4 }, 4200)">
                    <div class="flex items-center justify-between gap-3 pb-3 border-b border-outline">
                        <span class="font-headline font-bold text-sm text-on-surface">Live suggestions</span>
                        <span class="inline-flex items-center gap-2 text-[10px] font-bold uppercase tracking-widest text-primary">
                            <span class="w-2 h-2 rounded-full bg-primary-container live-dot" aria-hidden="true"></span> Updating
                        </span>
                    </div>
                    <div class="relative mt-3 min-h-[72px]">
                        <div x-show="tip === 0" x-cloak class="flex gap-3 text-sm text-on-surface-variant leading-relaxed"><span class="material-symbols-outlined text-primary flex-shrink-0" aria-hidden="true">event_note</span><span>3 members expire today. WhatsApp renewal reminders are queued for 6:00 PM.</span></div>
                        <div x-show="tip === 1" x-cloak class="flex gap-3 text-sm text-on-surface-variant leading-relaxed"><span class="material-symbols-outlined text-primary flex-shrink-0" aria-hidden="true">sensors</span><span>Gate #1 synced. 1,240 check-ins logged today with zero register entries.</span></div>
                        <div x-show="tip === 2" x-cloak class="flex gap-3 text-sm text-on-surface-variant leading-relaxed"><span class="material-symbols-outlined text-primary flex-shrink-0" aria-hidden="true">receipt_long</span><span>₹2,499 collected via UPI. GST invoice sent on WhatsApp.</span></div>
                        <div x-show="tip === 3" x-cloak class="flex gap-3 text-sm text-on-surface-variant leading-relaxed"><span class="material-symbols-outlined text-primary flex-shrink-0" aria-hidden="true">bolt</span><span>A new Instagram lead replied. A trial session is booked for 5 PM.</span></div>
                    </div>
                </div>

                <div class="flex flex-wrap gap-3">
                    <button wire:click="startFreeTrial" wire:loading.attr="disabled" wire:target="startFreeTrial" class="cursor-pointer inline-flex items-center gap-2 bg-primary text-white px-6 py-3.5 rounded-full font-headline font-bold text-sm hover:bg-primary-dim transition-colors disabled:opacity-70">
                        Open your free trial <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                    </button>
                    <a href="{{ route('request-demo') }}" class="inline-flex items-center gap-2 px-6 py-3.5 bg-white border border-outline text-primary rounded-full font-headline font-bold text-sm hover:border-primary transition-colors">Book a demo</a>
                </div>
            </div>

            <div class="lg:col-span-7 reveal" style="--reveal-delay:120ms;">
                <div class="rounded-[26px] border border-outline bg-white shadow-[0_30px_60px_-36px_rgba(22,53,31,0.45)] overflow-hidden">
                    {{-- App window chrome --}}
                    <div class="flex items-center gap-2 px-3.5 py-2 bg-surface-container border-b border-outline">
                        <span class="flex gap-1.5 flex-shrink-0" aria-hidden="true">
                            <span class="w-2 h-2 rounded-full bg-[#D9A79A]"></span>
                            <span class="w-2 h-2 rounded-full bg-[#E3D59B]"></span>
                            <span class="w-2 h-2 rounded-full bg-[#B5D3A6]"></span>
                        </span>
                        <span class="mx-auto flex items-center justify-center gap-1.5 rounded-full border border-outline bg-white px-3 py-1 text-[9px] sm:text-[10px] font-mono text-on-surface-variant min-w-0 w-full max-w-[260px]">
                            <span class="material-symbols-outlined text-[12px] text-primary flex-shrink-0" aria-hidden="true">lock</span>
                            <span class="truncate">app.fluxfitness.in/owner/dashboard</span>
                        </span>
                        <span class="hidden sm:inline text-[9px] font-mono font-bold text-primary flex-shrink-0">Sample data</span>
                    </div>

                    <div class="flex items-stretch bg-surface-container-low">
                        {{-- Sidebar --}}
                        <aside class="hidden md:flex w-36 flex-shrink-0 bg-primary text-white/70 flex-col p-2.5" aria-label="Dashboard navigation preview">
                            <div class="flex items-center gap-1.5 px-1.5 py-2 mb-1.5">
                                <span class="w-5 h-5 rounded-md bg-primary-container text-on-primary-container flex items-center justify-center flex-shrink-0"><span class="material-symbols-outlined text-[13px]" aria-hidden="true">fitness_center</span></span>
                                <span class="font-headline font-extrabold text-[11px] text-white truncate">FluxFitness</span>
                            </div>
                            <div class="space-y-0.5 text-[10px] font-semibold">
                                <div class="flex items-center gap-2 rounded-lg bg-primary-container text-on-primary-container px-2 py-1.5 font-bold"><span class="material-symbols-outlined text-[14px]" aria-hidden="true">dashboard</span> Dashboard</div>
                                <div class="flex items-center gap-2 rounded-lg px-2 py-1.5"><span class="material-symbols-outlined text-[14px]" aria-hidden="true">group</span> Members</div>
                                <div class="flex items-center gap-2 rounded-lg px-2 py-1.5"><span class="material-symbols-outlined text-[14px]" aria-hidden="true">payments</span> Payments</div>
                                <div class="flex items-center gap-2 rounded-lg px-2 py-1.5"><span class="material-symbols-outlined text-[14px]" aria-hidden="true">fingerprint</span> Attendance</div>
                                <div class="flex items-center gap-2 rounded-lg px-2 py-1.5"><span class="material-symbols-outlined text-[14px]" aria-hidden="true">filter_alt</span> Leads</div>
                                <div class="flex items-center gap-2 rounded-lg px-2 py-1.5"><span class="material-symbols-outlined text-[14px]" aria-hidden="true">query_stats</span> Reports</div>
                            </div>
                            <div class="mt-auto pt-2 border-t border-white/15 flex items-center gap-1.5 px-1">
                                <span class="w-5 h-5 rounded-full bg-white/15 flex items-center justify-center text-[8px] font-bold text-white flex-shrink-0">IO</span>
                                <span class="text-[9px] text-white/60 truncate">IronCore · Kothrud</span>
                            </div>
                        </aside>

                        {{-- Main dashboard canvas --}}
                        <div class="flex-1 min-w-0 p-3 sm:p-3.5 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="font-headline font-extrabold text-sm sm:text-base text-on-surface leading-tight truncate">Owner dashboard</div>
                                    <div class="text-[9px] sm:text-[10px] text-on-surface-variant truncate">IronCore Fitness · Kothrud branch</div>
                                </div>
                                <div class="flex items-center gap-1.5 flex-shrink-0">
                                    <span class="hidden sm:inline-flex items-center gap-1 rounded-full bg-white border border-outline px-2.5 py-1 text-[9px] font-semibold text-on-surface-variant"><span class="material-symbols-outlined text-[12px]" aria-hidden="true">calendar_today</span> Today · Dec 21</span>
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-primary-container px-2.5 py-1 text-[9px] font-bold text-on-primary-container"><span class="w-1.5 h-1.5 rounded-full bg-primary live-dot" aria-hidden="true"></span> Live</span>
                                </div>
                            </div>

                            {{-- KPI cards --}}
                            <div class="grid grid-cols-2 md:grid-cols-3 gap-2">
                                <div class="bg-white border border-outline rounded-xl p-2.5 sm:p-3">
                                    <div class="text-[9px] font-bold uppercase tracking-wider text-on-surface-variant">Monthly collection</div>
                                    <div class="mt-1.5 flex items-baseline gap-1.5 flex-wrap">
                                        <span class="font-headline font-bold text-lg sm:text-xl text-on-surface tabular-nums">₹4,82,500</span>
                                        <span class="text-[9px] font-mono font-bold text-primary">+28.4%</span>
                                    </div>
                                    <div class="mt-0.5 text-[9px] text-on-surface-variant">vs last month</div>
                                </div>
                                <div class="bg-white border border-outline rounded-xl p-2.5 sm:p-3">
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="text-[9px] font-bold uppercase tracking-wider text-on-surface-variant">Floor density</span>
                                        <span class="text-[9px] font-mono font-bold text-primary tabular-nums">68/80</span>
                                    </div>
                                    <div class="mt-1.5 font-headline font-bold text-lg sm:text-xl text-on-surface tabular-nums">85% <span class="text-xs font-bold text-on-surface-variant">capacity</span></div>
                                    <div class="mt-2 h-1.5 rounded-full bg-outline overflow-hidden"><div class="h-full w-[85%] rounded-full bg-primary-container"></div></div>
                                </div>
                                <div class="col-span-2 md:col-span-1 bg-white border border-outline rounded-xl p-2.5 sm:p-3">
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="text-[9px] font-bold uppercase tracking-wider text-on-surface-variant">Renewals due</span>
                                        <span class="material-symbols-outlined text-[14px] text-primary" aria-hidden="true">schedule_send</span>
                                    </div>
                                    <div class="mt-1.5 font-headline font-bold text-lg sm:text-xl text-on-surface tabular-nums">3 <span class="text-xs font-bold text-on-surface-variant">today</span></div>
                                    <div class="mt-0.5 text-[9px] text-on-surface-variant">WhatsApp reminders queued for 6:00 PM</div>
                                </div>
                            </div>

                            {{-- Chart + live check-ins --}}
                            <div class="grid sm:grid-cols-5 gap-2">
                                <div class="sm:col-span-3 bg-white border border-outline rounded-xl p-3">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="text-[10px] font-bold text-on-surface">Collections</div>
                                            <div class="text-[9px] text-on-surface-variant">Last 6 months</div>
                                        </div>
                                        <span class="rounded-full bg-surface-container px-2 py-0.5 text-[9px] font-semibold text-on-surface-variant flex-shrink-0">₹ in lakhs</span>
                                    </div>
                                    <div class="mt-2.5 flex items-end gap-2 h-[104px]" aria-hidden="true">
                                        <div class="flex-1 flex flex-col items-center justify-end gap-1 h-full"><div class="w-full max-w-[30px] rounded-t-md bg-[#DCE7D6]" style="height: 46%"></div><span class="text-[8px] font-semibold text-on-surface-variant">Jul</span></div>
                                        <div class="flex-1 flex flex-col items-center justify-end gap-1 h-full"><div class="w-full max-w-[30px] rounded-t-md bg-[#DCE7D6]" style="height: 54%"></div><span class="text-[8px] font-semibold text-on-surface-variant">Aug</span></div>
                                        <div class="flex-1 flex flex-col items-center justify-end gap-1 h-full"><div class="w-full max-w-[30px] rounded-t-md bg-[#DCE7D6]" style="height: 50%"></div><span class="text-[8px] font-semibold text-on-surface-variant">Sep</span></div>
                                        <div class="flex-1 flex flex-col items-center justify-end gap-1 h-full"><div class="w-full max-w-[30px] rounded-t-md bg-[#DCE7D6]" style="height: 63%"></div><span class="text-[8px] font-semibold text-on-surface-variant">Oct</span></div>
                                        <div class="flex-1 flex flex-col items-center justify-end gap-1 h-full"><div class="w-full max-w-[30px] rounded-t-md bg-[#DCE7D6]" style="height: 72%"></div><span class="text-[8px] font-semibold text-on-surface-variant">Nov</span></div>
                                        <div class="flex-1 flex flex-col items-center justify-end gap-1 h-full"><div class="w-full max-w-[30px] rounded-t-md bg-primary-container" style="height: 86%"></div><span class="text-[8px] font-bold text-on-surface">Dec</span></div>
                                    </div>
                                </div>
                                <div class="sm:col-span-2 bg-white border border-outline rounded-xl p-3 flex flex-col">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] font-bold text-on-surface">Live check-ins</span>
                                        <span class="inline-flex items-center gap-1 text-[8.5px] font-bold text-primary flex-shrink-0"><span class="w-1.5 h-1.5 rounded-full bg-primary-container live-dot" aria-hidden="true"></span> Gate #1</span>
                                    </div>
                                    <div class="mt-2 space-y-1.5">
                                        <div class="flex items-center gap-2 rounded-lg border border-outline bg-surface-container-lowest px-2 py-1.5">
                                            <span class="w-6 h-6 rounded-full bg-primary-container/50 text-on-primary-container text-[8px] font-bold flex items-center justify-center flex-shrink-0">RM</span>
                                            <div class="min-w-0 flex-1"><div class="text-[9.5px] font-bold text-on-surface truncate">Rohan Mehta</div><div class="text-[8.5px] text-on-surface-variant truncate">Gold Annual · 0.2s PASS</div></div>
                                            <span class="font-mono text-[8px] text-on-surface-variant flex-shrink-0">06:42</span>
                                        </div>
                                        <div class="flex items-center gap-2 rounded-lg border border-outline bg-surface-container-lowest px-2 py-1.5">
                                            <span class="w-6 h-6 rounded-full bg-primary/10 text-primary text-[8px] font-bold flex items-center justify-center flex-shrink-0">AD</span>
                                            <div class="min-w-0 flex-1"><div class="text-[9.5px] font-bold text-on-surface truncate">Aditya</div><div class="text-[8.5px] text-on-surface-variant truncate">1-day trial · QR pass</div></div>
                                            <span class="font-mono text-[8px] text-on-surface-variant flex-shrink-0">06:41</span>
                                        </div>
                                        <div class="flex items-center justify-between gap-2 rounded-lg border border-[#E8C4BB] bg-[#F4D9D2] px-2 py-1.5">
                                            <span class="text-[9px] font-bold text-[#B02E18] truncate">Gate locked · expired member</span>
                                            <span class="font-mono text-[8px] text-[#B02E18]/80 flex-shrink-0">06:45</span>
                                        </div>
                                    </div>
                                    <div class="mt-auto pt-2 border-t border-outline flex items-center justify-between gap-2 text-[8.5px]">
                                        <span class="text-on-surface-variant truncate">Turnstile #1</span>
                                        <span class="font-bold text-primary flex-shrink-0">All devices online</span>
                                    </div>
                                </div>
                            </div>

                            {{-- Payments + reminders --}}
                            <div class="grid sm:grid-cols-5 gap-2">
                                <div class="sm:col-span-3 bg-white border border-outline rounded-xl p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] font-bold text-on-surface">Recent payments</span>
                                        <span class="text-[8.5px] font-semibold text-primary flex-shrink-0">GST invoice auto-sent</span>
                                    </div>
                                    <div class="mt-2 space-y-1.5">
                                        <div class="flex items-center justify-between gap-2 rounded-lg border border-outline bg-surface-container-lowest px-2.5 py-2">
                                            <div class="min-w-0"><div class="text-[9.5px] font-bold text-on-surface truncate">Rohan Mehta · Gold Annual</div><div class="text-[8.5px] text-on-surface-variant truncate">UPI · Today, 6:40 AM</div></div>
                                            <div class="text-right flex-shrink-0"><div class="font-mono text-[10px] font-bold text-on-surface tabular-nums">₹2,499</div><div class="text-[8px] font-bold text-primary">GST sent</div></div>
                                        </div>
                                        <div class="flex items-center justify-between gap-2 rounded-lg border border-outline bg-surface-container-lowest px-2.5 py-2">
                                            <div class="min-w-0"><div class="text-[9.5px] font-bold text-on-surface truncate">Karan S. · Monthly</div><div class="text-[8.5px] text-on-surface-variant truncate">UPI · Today, 6:12 AM</div></div>
                                            <div class="text-right flex-shrink-0"><div class="font-mono text-[10px] font-bold text-on-surface tabular-nums">₹1,999</div><div class="text-[8px] font-bold text-primary">GST sent</div></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="sm:col-span-2 bg-white border border-outline rounded-xl p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[10px] font-bold text-on-surface">Due reminders</span>
                                        <span class="text-[8.5px] font-mono font-bold text-primary flex-shrink-0">6:00 PM</span>
                                    </div>
                                    <div class="mt-2 space-y-1.5">
                                        <div class="flex items-center justify-between gap-2 rounded-lg border border-outline bg-surface-container-lowest px-2 py-1.5">
                                            <div class="min-w-0"><div class="text-[9px] font-bold text-on-surface truncate">Sameer K.</div><div class="text-[8px] text-on-surface-variant truncate">Expires in 3 days</div></div>
                                            <span class="rounded-full bg-primary-container px-1.5 py-0.5 text-[7.5px] font-bold text-on-primary-container flex-shrink-0">Queued</span>
                                        </div>
                                        <div class="flex items-center justify-between gap-2 rounded-lg border border-outline bg-surface-container-lowest px-2 py-1.5">
                                            <div class="min-w-0"><div class="text-[9px] font-bold text-on-surface truncate">Pooja</div><div class="text-[8px] text-on-surface-variant truncate">Expires Sunday</div></div>
                                            <span class="rounded-full bg-primary-container px-1.5 py-0.5 text-[7.5px] font-bold text-on-primary-container flex-shrink-0">Queued</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 4 · Feature showcase — scroll-driven, no clicks needed --}}
    <section id="features" class="py-16 sm:py-24 bg-white">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="max-w-3xl reveal">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Every moving part, handled.</h2>
                <p class="mt-4 text-on-surface-variant text-sm sm:text-base leading-relaxed">Every module works on its own. Scroll through all three — the rail follows whichever one is in view, nothing is hidden behind a click.</p>
            </div>

            <div class="mt-10 grid lg:grid-cols-12 gap-6 lg:gap-10 items-start"
                x-data="{
                    active: 1,
                    go(n) {
                        this.active = n;
                        const el = document.getElementById('feature-step-' + n);
                        if (!el) return;
                        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                        el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
                    },
                    init() {
                        const cards = [...document.querySelectorAll('[data-feature-card]')];
                        if (!cards.length || !('IntersectionObserver' in window)) return;
                        const observer = new IntersectionObserver((entries) => {
                            entries.forEach((entry) => {
                                if (entry.isIntersecting) this.active = Number(entry.target.dataset.featureCard);
                            });
                        }, { rootMargin: '-45% 0px -45% 0px', threshold: 0 });
                        cards.forEach((card) => observer.observe(card));
                    }
                }">
                {{-- Desktop sticky rail --}}
                <nav class="hidden lg:block lg:col-span-4 xl:col-span-3 lg:sticky lg:top-28" aria-label="FluxFitness modules">
                    <div class="paper-card p-2 space-y-1.5">
                        @foreach ($featureSteps as $fs)
                            <button type="button" @click="go({{ $fs['n'] }})" :aria-current="active === {{ $fs['n'] }} ? 'true' : 'false'"
                                :class="active === {{ $fs['n'] }} ? 'bg-primary border-primary text-white' : 'bg-white border-transparent text-on-surface-variant hover:border-outline hover:text-on-surface'"
                                class="w-full flex items-center gap-3.5 p-3 rounded-2xl border text-left transition-colors cursor-pointer">
                                <span :class="active === {{ $fs['n'] }} ? 'bg-primary-container text-on-primary-container' : 'bg-surface-container text-on-surface-variant'" class="w-9 h-9 rounded-xl flex items-center justify-center font-mono text-[11px] font-bold flex-shrink-0 transition-colors">{{ str_pad((string) $fs['n'], 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="min-w-0">
                                    <span class="block font-headline font-bold text-base truncate">{{ $fs['title'] }}</span>
                                    <span class="block text-[11px] truncate opacity-70">{{ $fs['sub'] }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                    <p class="mt-4 px-2 text-xs text-on-surface-variant flex items-center gap-2">
                        <span class="material-symbols-outlined text-base text-primary" aria-hidden="true">swipe_vertical</span>
                        Every module stays on screen — nothing is hidden behind a click.
                    </p>
                </nav>

                {{-- Mobile sticky module bar --}}
                <div class="lg:hidden sticky top-[80px] z-20 -mx-4 px-4 py-2 bg-white border-b border-outline">
                    <div class="grid grid-cols-3 gap-1.5">
                        @foreach ($featureSteps as $fs)
                            <button type="button" @click="go({{ $fs['n'] }})" :aria-current="active === {{ $fs['n'] }} ? 'true' : 'false'"
                                :class="active === {{ $fs['n'] }} ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant'"
                                class="py-2 px-1 rounded-xl border text-center transition-colors cursor-pointer">
                                <span class="block font-mono text-[10px] font-bold opacity-80">{{ str_pad((string) $fs['n'], 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="block text-[10px] font-bold truncate">{{ $fs['short'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Stacked module cards --}}
                <div class="lg:col-span-8 xl:col-span-9 space-y-5 sm:space-y-6">
                    {{-- Module 1 · WhatsApp dues --}}
                    <article id="feature-step-1" data-feature-card="1" :class="active === 1 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[260px] sm:min-h-[320px] lg:min-h-[380px] overflow-hidden bg-[#EEF6D2] flex items-center justify-center p-5 sm:p-8">
                                <div class="absolute -top-10 -right-8 w-44 h-44 rounded-full bg-white/55" aria-hidden="true"></div>
                                <div class="absolute -bottom-12 -left-10 w-40 h-40 rounded-[2rem] bg-primary-container/60" aria-hidden="true"></div>
                                <div class="relative w-full max-w-[340px] sm:max-w-[380px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]">
                                    <div class="flex items-center justify-between pb-2.5 border-b border-outline text-[11px]"><span class="font-bold text-on-surface">FluxFitness · WhatsApp</span><span class="text-primary font-bold">Verified</span></div>
                                    <div class="mt-3 space-y-2.5 text-xs text-on-surface">
                                        <p class="leading-relaxed">"Hi Sameer! Your Gold membership at IronCore Fitness expires in <strong>3 days</strong>."</p>
                                        <div class="bg-surface-container rounded-lg p-2.5 text-[11px] flex justify-between gap-2"><span>Renewal · ₹2,499</span><span class="text-primary font-bold flex-shrink-0">Pay via UPI →</span></div>
                                        <div class="text-[10px] text-on-surface-variant text-right">Delivered 10:45 AM · Read ✓✓</div>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">01</span>
                                <h3 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">Expiry notices that collect for you</h3>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">FluxFitness tracks renewal dates, alerts members three days prior on official WhatsApp, and hands them a UPI QR for instant payment.</p>
                                <div class="mt-5 flex flex-wrap gap-2 text-xs font-semibold"><span class="px-3 py-1.5 rounded-full bg-primary text-primary-container">Automatic due recovery</span><span class="px-3 py-1.5 rounded-full bg-surface-container text-on-surface-variant">Instant GST invoices</span></div>
                            </div>
                        </div>
                    </article>

                    {{-- Module 2 · Biometric attendance --}}
                    <article id="feature-step-2" data-feature-card="2" :class="active === 2 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[260px] sm:min-h-[320px] lg:min-h-[380px] overflow-hidden bg-[#F4F6ED] flex items-center justify-center p-5 sm:p-8">
                                <div class="absolute -top-12 -left-10 w-48 h-48 rounded-full bg-white/70" aria-hidden="true"></div>
                                <div class="absolute -bottom-14 -right-8 w-44 h-44 rounded-[2rem] bg-primary-container/55" aria-hidden="true"></div>
                                <div class="relative w-full max-w-[340px] sm:max-w-[380px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]">
                                    <div class="flex justify-between text-[11px] font-bold uppercase tracking-wider text-on-surface"><span>Floor density</span><span class="text-primary">Sample preview</span></div>
                                    <div class="mt-3 flex justify-between gap-2 text-xs text-on-surface-variant"><span>Peak morning rush · 6:30–9:30 AM</span><span class="text-primary font-bold flex-shrink-0">85% full</span></div>
                                    <div class="mt-2 h-2.5 rounded-full bg-outline overflow-hidden"><div class="h-full rounded-full bg-primary-container w-[85%]"></div></div>
                                    <div class="mt-3.5 bg-surface-container rounded-xl p-3 text-xs flex justify-between gap-2"><span class="text-on-surface-variant">Turnstile &amp; QR gate</span><span class="text-primary font-mono font-bold flex-shrink-0">Gate sync</span></div>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">02</span>
                                <h3 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">The gate knows who's paid</h3>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">Fingerprint, face and dynamic QR check-ins replace the register book. Expired members are stopped at the turnstile without a front-desk confrontation.</p>
                                <div class="mt-5 flex flex-wrap gap-2 text-xs font-semibold"><span class="px-3 py-1.5 rounded-full bg-primary text-primary-container">Contactless check-in</span><span class="px-3 py-1.5 rounded-full bg-surface-container text-on-surface-variant">Auto inactivity nudges</span></div>
                            </div>
                        </div>
                    </article>

                    {{-- Module 3 · Instagram lead CRM --}}
                    <article id="feature-step-3" data-feature-card="3" :class="active === 3 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[260px] sm:min-h-[320px] lg:min-h-[380px] overflow-hidden bg-[#EEF6D2] flex items-center justify-center p-5 sm:p-8">
                                <div class="absolute -top-12 -right-10 w-48 h-48 rounded-full bg-white/55" aria-hidden="true"></div>
                                <div class="absolute -bottom-12 -left-8 w-44 h-44 rounded-[2rem] bg-primary-container/60" aria-hidden="true"></div>
                                <div class="relative w-full max-w-[340px] sm:max-w-[380px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]">
                                    <div class="flex justify-between gap-2 text-[11px] font-bold uppercase tracking-wider pb-2 border-b border-outline"><span class="text-on-surface">Meta lead pipeline</span><span class="text-primary flex-shrink-0">Sample campaign</span></div>
                                    <div class="mt-3 space-y-2">
                                        <div class="bg-surface-container-lowest border border-outline rounded-xl p-3 text-xs space-y-1"><div class="flex justify-between gap-2 font-bold text-on-surface"><span>Rohit Verma</span><span class="text-primary flex-shrink-0">New Instagram lead</span></div><div class="text-[11px] text-on-surface-variant">Goal: weight loss · WhatsApp pass sent automatically</div></div>
                                        <div class="bg-surface-container-lowest border border-outline rounded-xl p-3 text-xs flex justify-between gap-2"><span class="text-on-surface-variant">Trial session scheduled today</span><span class="px-2 py-0.5 rounded-full bg-primary-container text-on-primary-container font-bold text-[10px] flex-shrink-0">High intent</span></div>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">03</span>
                                <h3 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">Ad clicks become walk-ins</h3>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">Leads from Instagram and Facebook ads land in your CRM and get a free trial pass on WhatsApp before your competitors even reply.</p>
                                <div class="mt-5 flex flex-wrap gap-2 text-xs font-semibold"><span class="px-3 py-1.5 rounded-full bg-primary text-primary-container">Faster trial show-ups</span><span class="px-3 py-1.5 rounded-full bg-surface-container text-on-surface-variant">Auto receptionist alerts</span></div>
                            </div>
                        </div>
                    </article>
                </div>
            </div>
        </div>
    </section>

    {{-- 5 · Parallax proof band --}}
    <section class="relative py-24 sm:py-32 overflow-hidden bg-surface-container">
        <div class="absolute inset-0 pointer-events-none" aria-hidden="true">
            <div class="parallax-layer absolute top-[10%] left-[-6%] w-[280px] h-[280px] rounded-full bg-primary-container/40" data-parallax="0.16"></div>
            <div class="parallax-layer absolute bottom-[-25%] right-[-4%] w-[440px] h-[440px] rounded-full bg-primary/10" data-parallax="-0.1"></div>
            <div class="parallax-layer absolute top-[22%] right-[16%] w-16 h-16 rounded-3xl bg-primary-container/50 rotate-12" data-parallax="0.24"></div>
        </div>
        <div class="container mx-auto px-4 sm:px-6 max-w-5xl relative z-10 text-center reveal">
            <h2 class="font-headline font-extrabold text-4xl sm:text-7xl leading-[0.95] tracking-[-0.05em] text-on-surface text-balance">Less chasing.<br /><span class="text-primary">More growing.</span></h2>
            <p class="mt-7 mx-auto max-w-[58ch] text-on-surface-variant text-sm sm:text-lg leading-relaxed">Owners stop spending evenings on payment calls and start seeing exactly where the business stands. That is the whole idea behind FluxFitness.</p>
        </div>
    </section>

    {{-- 6 · Solutions — manual vs Flux comparison, journey, calculator --}}
    <section id="solutions" class="py-16 sm:py-24 bg-[#FBFAF6]">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl space-y-14 sm:space-y-20">
            <div class="max-w-3xl reveal">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">The same day. Two very different gyms.</h2>
                <p class="mt-4 text-on-surface-variant text-sm sm:text-base leading-relaxed">Drag the centre grip to compare both sides of the same day. Left is the register book run by hand; right is IronCore Fitness running on FluxFitness.</p>
            </div>

            <div class="paper-card p-4 sm:p-6 reveal" x-data="{ pos: 50 }">
                <div class="flex items-center justify-between gap-3 px-1 sm:px-2 pb-4">
                    <span class="inline-flex items-center gap-1.5 text-[10px] sm:text-[11px] font-bold uppercase tracking-[0.16em] text-[#7A3A24]">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">edit_note</span> By hand
                    </span>
                    <span class="hidden sm:inline-flex items-center gap-1.5 text-[10px] font-bold uppercase tracking-[0.16em] text-on-surface-variant">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">swap_horiz</span> Drag to compare
                    </span>
                    <span class="inline-flex items-center gap-1.5 text-[10px] sm:text-[11px] font-bold uppercase tracking-[0.16em] text-primary">
                        With FluxFitness <span class="material-symbols-outlined text-base" aria-hidden="true">verified</span>
                    </span>
                </div>

                {{-- Tablet and up: resizable split panes — both sides stay readable at rest --}}
                <div class="hidden sm:block relative h-[460px] rounded-2xl border border-outline overflow-hidden select-none focus-within:ring-2 focus-within:ring-primary focus-within:ring-offset-2">
                    <div class="absolute inset-y-0 left-0 bg-[#FCEFE7] overflow-hidden" :style="'width:' + pos + '%'">
                        <div class="h-full w-full p-5 lg:p-7 flex flex-col">
                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-[#DDB6A4]">
                                <span class="font-headline font-bold text-sm text-[#7A3A24] truncate">Register book · by hand</span>
                                <span class="text-[10px] font-bold uppercase tracking-widest text-[#7A3A24]/70 flex-shrink-0">Manual</span>
                            </div>
                            <div class="mt-4 space-y-2.5">
                                @foreach ($comparisonRows as $row)
                                    <div class="h-[60px] border border-[#DDB6A4] bg-white/70 rounded-xl px-3.5 flex items-center justify-between gap-3">
                                        <span class="text-[11px] lg:text-xs text-[#7A3A24] leading-snug line-clamp-2">{{ $row['manual'] }}</span>
                                        <span class="material-symbols-outlined text-[#B02E18] text-lg flex-shrink-0" aria-hidden="true">{{ $row['manualIcon'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <p class="mt-auto pt-4 text-[11px] lg:text-xs font-bold text-[#7A3A24] flex items-center gap-2"><span class="material-symbols-outlined text-base flex-shrink-0" aria-hidden="true">history</span> Chased by hand, whenever someone remembers</p>
                        </div>
                    </div>
                    <div class="absolute inset-y-0 right-0 bg-white overflow-hidden" :style="'width: calc(100% - ' + pos + '%)'">
                        <div class="h-full w-full p-5 lg:p-7 flex flex-col">
                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline">
                                <span class="font-headline font-bold text-sm text-on-surface truncate">IronCore Fitness · Today</span>
                                <span class="text-[10px] font-bold uppercase tracking-widest text-primary flex-shrink-0">FluxFitness</span>
                            </div>
                            <div class="mt-4 space-y-2.5">
                                @foreach ($comparisonRows as $row)
                                    <div class="h-[60px] border border-outline bg-surface-container-lowest rounded-xl px-3.5 flex items-center justify-between gap-3">
                                        <span class="text-[11px] lg:text-xs text-on-surface leading-snug line-clamp-2">{{ $row['flux'] }}</span>
                                        <span class="material-symbols-outlined text-primary text-lg flex-shrink-0" aria-hidden="true">{{ $row['fluxIcon'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                            <p class="mt-auto pt-4 text-[11px] lg:text-xs font-bold text-primary flex items-center gap-2"><span class="material-symbols-outlined text-base flex-shrink-0" aria-hidden="true">bolt</span> Tracked, reminded and collected on its own</p>
                        </div>
                    </div>
                    <div class="absolute inset-y-0 w-[2px] -translate-x-1/2 bg-primary z-10 pointer-events-none" :style="'left:' + pos + '%'" aria-hidden="true"></div>
                    <div class="absolute top-1/2 -translate-x-1/2 -translate-y-1/2 w-11 h-11 rounded-full bg-white border-2 border-primary z-10 flex items-center justify-center pointer-events-none shadow-[0_8px_20px_-8px_rgba(22,53,31,0.4)]" :style="'left:' + pos + '%'" aria-hidden="true">
                        <span class="material-symbols-outlined text-primary text-lg">compare_arrows</span>
                    </div>
                    <input type="range" min="28" max="72" step="1" x-model.number="pos" class="compare-range" aria-label="Drag to compare the manual register with FluxFitness" />
                </div>

                {{-- Mobile: both sides stacked, no drag needed --}}
                <div class="sm:hidden space-y-3">
                    <div class="rounded-2xl border border-[#DDB6A4] bg-[#FCEFE7] p-4">
                        <div class="flex items-center justify-between gap-2 pb-3 border-b border-[#DDB6A4]">
                            <span class="font-headline font-bold text-sm text-[#7A3A24]">Register book · by hand</span>
                            <span class="text-[10px] font-bold uppercase tracking-widest text-[#7A3A24]/70 flex-shrink-0">Manual</span>
                        </div>
                        <div class="mt-3 space-y-2">
                            @foreach ($comparisonRows as $row)
                                <div class="min-h-[46px] border border-[#DDB6A4] bg-white/70 rounded-xl px-3 py-2 flex items-center justify-between gap-2">
                                    <span class="text-[11px] text-[#7A3A24] leading-snug">{{ $row['manual'] }}</span>
                                    <span class="material-symbols-outlined text-[#B02E18] text-base flex-shrink-0" aria-hidden="true">{{ $row['manualIcon'] }}</span>
                                </div>
                            @endforeach
                        </div>
                        <p class="mt-3 text-[11px] font-bold text-[#7A3A24] flex items-center gap-2"><span class="material-symbols-outlined text-base flex-shrink-0" aria-hidden="true">history</span> Chased by hand, whenever someone remembers</p>
                    </div>
                    <div class="rounded-2xl border border-outline bg-white p-4">
                        <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline">
                            <span class="font-headline font-bold text-sm text-on-surface">IronCore Fitness · Today</span>
                            <span class="text-[10px] font-bold uppercase tracking-widest text-primary flex-shrink-0">FluxFitness</span>
                        </div>
                        <div class="mt-3 space-y-2">
                            @foreach ($comparisonRows as $row)
                                <div class="min-h-[46px] border border-outline bg-surface-container-lowest rounded-xl px-3 py-2 flex items-center justify-between gap-2">
                                    <span class="text-[11px] text-on-surface leading-snug">{{ $row['flux'] }}</span>
                                    <span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">{{ $row['fluxIcon'] }}</span>
                                </div>
                            @endforeach
                        </div>
                        <p class="mt-3 text-[11px] font-bold text-primary flex items-center gap-2"><span class="material-symbols-outlined text-base flex-shrink-0" aria-hidden="true">bolt</span> Tracked, reminded and collected on its own</p>
                    </div>
                </div>
            </div>

            {{-- Member journey — scroll-driven rail with parallax scenes --}}
            <div class="reveal">
                <h3 class="font-headline font-extrabold text-3xl sm:text-4xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">One member, four automatic steps.</h3>
                <p class="mt-3 text-on-surface-variant text-sm sm:text-base leading-relaxed max-w-[62ch]">Scroll through the journey — each step lights up as it comes into view, and every one runs without the front desk lifting a finger.</p>
            </div>

            <div class="grid lg:grid-cols-12 gap-6 lg:gap-10 items-start"
                x-data="{
                    step: 1,
                    go(n) {
                        this.step = n;
                        const el = document.getElementById('journey-step-' + n);
                        if (!el) return;
                        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                        el.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'center' });
                    },
                    init() {
                        const cards = [...document.querySelectorAll('[data-journey-card]')];
                        if (!cards.length || !('IntersectionObserver' in window)) return;
                        const observer = new IntersectionObserver((entries) => {
                            entries.forEach((entry) => {
                                if (entry.isIntersecting) this.step = Number(entry.target.dataset.journeyCard);
                            });
                        }, { rootMargin: '-45% 0px -45% 0px', threshold: 0 });
                        cards.forEach((card) => observer.observe(card));
                    }
                }">
                {{-- Desktop sticky rail --}}
                <nav class="hidden lg:block lg:col-span-4 xl:col-span-3 lg:sticky lg:top-28" aria-label="Member journey steps">
                    <div class="paper-card p-2 space-y-1.5">
                        @foreach ($journeySteps as $js)
                            <button type="button" @click="go({{ $js['n'] }})" :aria-current="step === {{ $js['n'] }} ? 'step' : 'false'"
                                :class="step === {{ $js['n'] }} ? 'bg-primary border-primary text-white' : 'bg-white border-transparent text-on-surface-variant hover:border-outline hover:text-on-surface'"
                                class="w-full flex items-center gap-3.5 p-3 rounded-2xl border text-left transition-colors cursor-pointer">
                                <span :class="step === {{ $js['n'] }} ? 'bg-primary-container text-on-primary-container' : 'bg-surface-container text-on-surface-variant'" class="w-9 h-9 rounded-xl flex items-center justify-center font-mono text-[11px] font-bold flex-shrink-0 transition-colors">{{ str_pad((string) $js['n'], 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="min-w-0">
                                    <span class="block font-headline font-bold text-base truncate">{{ $js['title'] }}</span>
                                    <span class="block text-[11px] truncate opacity-70">{{ $js['sub'] }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                    <p class="mt-4 px-2 text-xs text-on-surface-variant flex items-center gap-2">
                        <span class="material-symbols-outlined text-base text-primary" aria-hidden="true">swipe_vertical</span>
                        Keep scrolling — the active step follows you.
                    </p>
                </nav>

                {{-- Mobile sticky step bar --}}
                <div class="lg:hidden sticky top-[80px] z-20 -mx-4 px-4 py-2 bg-[#FBFAF6] border-b border-outline">
                    <div class="grid grid-cols-4 gap-1.5">
                        @foreach ($journeySteps as $js)
                            <button type="button" @click="go({{ $js['n'] }})" :aria-current="step === {{ $js['n'] }} ? 'step' : 'false'"
                                :class="step === {{ $js['n'] }} ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant'"
                                class="py-2 px-1 rounded-xl border text-center transition-colors cursor-pointer">
                                <span class="block font-mono text-[10px] font-bold opacity-80">{{ str_pad((string) $js['n'], 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="block text-[10px] font-bold truncate">{{ $js['short'] }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- Stacked step cards --}}
                <div class="lg:col-span-8 xl:col-span-9 space-y-5 sm:space-y-6">
                    {{-- Step 1 · Lead capture --}}
                    <article id="journey-step-1" data-journey-card="1" :class="step === 1 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[280px] sm:min-h-[330px] lg:min-h-[400px] overflow-hidden bg-[#EEF6D2] flex items-center justify-center p-5 sm:p-8">
                                <div class="journey-parallax absolute -top-10 -right-8 w-44 h-44 sm:w-56 sm:h-56 rounded-full bg-white/55" style="--parallax-depth: -38px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute -bottom-12 -left-10 w-40 h-40 sm:w-48 sm:h-48 rounded-[2rem] bg-primary-container/60" style="--parallax-depth: 26px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute top-8 left-6 w-14 h-14 rounded-2xl bg-primary/10" style="--parallax-depth: -20px;" aria-hidden="true"></div>
                                <div class="journey-parallax relative w-full max-w-[330px] sm:max-w-[368px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]" style="--parallax-depth: 18px;">
                                    <div class="flex items-center justify-between pb-2.5 border-b border-outline">
                                        <span class="flex items-center gap-1.5 text-[11px] font-bold text-on-surface"><span class="material-symbols-outlined text-base text-primary" aria-hidden="true">chat</span> FluxFitness · WhatsApp</span>
                                        <span class="text-[10px] font-bold text-primary">Verified</span>
                                    </div>
                                    <div class="mt-3 space-y-2.5">
                                        <p class="bg-surface-container rounded-xl rounded-tl-md p-3 text-xs text-on-surface leading-relaxed">"Welcome Aditya! Here is your free 1-day trial pass for IronCore Gym."</p>
                                        <div class="bg-surface-container rounded-lg p-2.5 flex justify-between gap-2 text-[11px]"><span>Pass #IC-9924</span><span class="font-bold text-primary">Valid 48 hours</span></div>
                                        <div class="flex items-center gap-2 text-[10px] text-on-surface-variant"><span class="material-symbols-outlined text-sm text-primary" aria-hidden="true">bolt</span> Sent automatically the moment the ad lead lands</div>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">01</span>
                                <h4 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">A lead clicks an ad. A pass goes out.</h4>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">FluxFitness creates the CRM profile and sends an official WhatsApp greeting with a one-day trial QR code.</p>
                                <ul class="mt-5 space-y-2 text-xs sm:text-[13px] text-on-surface">
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Instant response</li>
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Dynamic trial QR</li>
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Meta &amp; WhatsApp sync</li>
                                </ul>
                            </div>
                        </div>
                    </article>

                    {{-- Step 2 · Biometric gate --}}
                    <article id="journey-step-2" data-journey-card="2" :class="step === 2 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[280px] sm:min-h-[330px] lg:min-h-[400px] overflow-hidden bg-[#F4F6ED] flex items-center justify-center p-5 sm:p-8">
                                <div class="journey-parallax absolute -top-12 -left-10 w-48 h-48 sm:w-60 sm:h-60 rounded-full bg-white/70" style="--parallax-depth: -38px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute -bottom-14 -right-8 w-44 h-44 sm:w-52 sm:h-52 rounded-[2rem] bg-primary-container/55" style="--parallax-depth: 26px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute top-6 right-8 w-12 h-12 rounded-2xl bg-primary/10" style="--parallax-depth: -20px;" aria-hidden="true"></div>
                                <div class="journey-parallax relative w-full max-w-[330px] sm:max-w-[368px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]" style="--parallax-depth: 18px;">
                                    <div class="flex items-center justify-between pb-2.5 border-b border-outline">
                                        <span class="flex items-center gap-1.5 text-[11px] font-bold text-on-surface"><span class="material-symbols-outlined text-base text-primary" aria-hidden="true">fingerprint</span> Turnstile #1 · live gate</span>
                                        <span class="flex items-center gap-1.5 text-[10px] font-bold text-primary"><span class="w-1.5 h-1.5 rounded-full bg-primary-container live-dot" aria-hidden="true"></span> Online</span>
                                    </div>
                                    <div class="mt-3 space-y-2">
                                        <div class="bg-surface-container rounded-lg p-2.5 flex items-center justify-between gap-2 text-[11px]"><span class="font-bold text-primary flex items-center gap-1.5"><span class="material-symbols-outlined text-base" aria-hidden="true">how_to_reg</span> Access granted · Turnstile #1</span><span class="font-mono text-[10px] text-on-surface-variant flex-shrink-0">06:42 AM</span></div>
                                        <div class="bg-[#F4D9D2] rounded-lg p-2.5 flex items-center justify-between gap-2 text-[11px]"><span class="font-bold text-[#B02E18] flex items-center gap-1.5"><span class="material-symbols-outlined text-base" aria-hidden="true">block</span> Gate locked · expired member</span><span class="font-mono text-[10px] text-[#B02E18]/80 flex-shrink-0">06:45 AM</span></div>
                                        <div class="flex items-center gap-2 text-[10px] text-on-surface-variant"><span class="material-symbols-outlined text-sm text-primary" aria-hidden="true">bolt</span> Instant verification · auto deflection</div>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">02</span>
                                <h4 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">The turnstile knows who's active.</h4>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">Expired members are denied entry with an audio chime and a renewal prompt sent to their phone.</p>
                                <ul class="mt-5 space-y-2 text-xs sm:text-[13px] text-on-surface">
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Instant verification</li>
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Auto deflection</li>
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Biometric &amp; QR check-ins</li>
                                </ul>
                            </div>
                        </div>
                    </article>

                    {{-- Step 3 · Due reminders --}}
                    <article id="journey-step-3" data-journey-card="3" :class="step === 3 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[280px] sm:min-h-[330px] lg:min-h-[400px] overflow-hidden bg-[#EEF6D2] flex items-center justify-center p-5 sm:p-8">
                                <div class="journey-parallax absolute -top-12 -right-10 w-48 h-48 sm:w-60 sm:h-60 rounded-full bg-white/55" style="--parallax-depth: -38px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute -bottom-12 -left-8 w-44 h-44 sm:w-52 sm:h-52 rounded-[2rem] bg-primary-container/60" style="--parallax-depth: 26px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute bottom-8 right-10 w-12 h-12 rounded-2xl bg-primary/10" style="--parallax-depth: -20px;" aria-hidden="true"></div>
                                <div class="journey-parallax relative w-full max-w-[330px] sm:max-w-[368px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]" style="--parallax-depth: 18px;">
                                    <div class="flex items-center justify-between pb-2.5 border-b border-outline">
                                        <span class="flex items-center gap-1.5 text-[11px] font-bold text-on-surface"><span class="material-symbols-outlined text-base text-primary" aria-hidden="true">schedule</span> FluxFitness · WhatsApp</span>
                                        <span class="text-[10px] font-bold text-primary">3 days to expiry</span>
                                    </div>
                                    <div class="mt-3 space-y-2.5">
                                        <p class="bg-surface-container rounded-xl rounded-tl-md p-3 text-xs text-on-surface leading-relaxed">"Hi Pooja! Your membership expires on Sunday. Renew now with 10% early bird discount."</p>
                                        <div class="bg-surface-container rounded-lg p-2.5 flex justify-between gap-2 text-[11px]"><span>Pay ₹1,999 via UPI</span><span class="font-bold text-primary flex-shrink-0">Click to pay →</span></div>
                                        <div class="flex items-center gap-2 text-[10px] text-on-surface-variant"><span class="material-symbols-outlined text-sm text-primary" aria-hidden="true">bolt</span> Automated reminders · dynamic UPI payment</div>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">03</span>
                                <h4 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">No awkward payment calls.</h4>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">Expiry dates are calculated automatically and polite WhatsApp notices go out three days prior with a one-tap UPI QR.</p>
                                <ul class="mt-5 space-y-2 text-xs sm:text-[13px] text-on-surface">
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> 3-day pre-expiry alert</li>
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Automated reminders</li>
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Dynamic UPI payment</li>
                                </ul>
                            </div>
                        </div>
                    </article>

                    {{-- Step 4 · UPI & GST invoice --}}
                    <article id="journey-step-4" data-journey-card="4" :class="step === 4 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[280px] sm:min-h-[330px] lg:min-h-[400px] overflow-hidden bg-[#F4F6ED] flex items-center justify-center p-5 sm:p-8">
                                <div class="journey-parallax absolute -top-10 -left-8 w-44 h-44 sm:w-56 sm:h-56 rounded-full bg-white/70" style="--parallax-depth: -38px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute -bottom-14 -right-10 w-44 h-44 sm:w-52 sm:h-52 rounded-[2rem] bg-primary-container/55" style="--parallax-depth: 26px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute top-7 left-8 w-12 h-12 rounded-2xl bg-primary/10" style="--parallax-depth: -20px;" aria-hidden="true"></div>
                                <div class="journey-parallax relative w-full max-w-[330px] sm:max-w-[368px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]" style="--parallax-depth: 18px;">
                                    <div class="flex items-center justify-between pb-2.5 border-b border-outline">
                                        <span class="flex items-center gap-1.5 text-[11px] font-bold text-on-surface"><span class="material-symbols-outlined text-base text-primary" aria-hidden="true">receipt_long</span> Invoice #INV-2026-883</span>
                                        <span class="text-[11px] font-bold text-primary flex-shrink-0">₹1,999.00</span>
                                    </div>
                                    <div class="mt-3 space-y-2.5">
                                        <div class="bg-surface-container rounded-lg p-2.5 flex justify-between gap-2 text-[11px]"><span class="text-on-surface-variant">GSTIN: 27AAAAA0000A1Z5</span><span class="font-bold text-on-surface flex-shrink-0">Compliant</span></div>
                                        <div class="bg-surface-container rounded-lg p-2.5 flex justify-between gap-2 text-[11px]"><span class="text-on-surface-variant">Auto-sent via WhatsApp</span><span class="font-bold text-primary flex-shrink-0">✓✓ Delivered</span></div>
                                        <div class="flex items-center gap-2 text-[10px] text-on-surface-variant"><span class="material-symbols-outlined text-sm text-primary" aria-hidden="true">bolt</span> Auto-renew · compliant GST PDF</div>
                                    </div>
                                    <span class="absolute -top-4 -right-4 w-11 h-11 rounded-full bg-primary-container border-2 border-white flex items-center justify-center shadow-[0_8px_18px_-8px_rgba(22,53,31,0.45)]" aria-hidden="true"><span class="material-symbols-outlined text-primary text-xl">check</span></span>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">04</span>
                                <h4 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">Paid, extended, invoiced.</h4>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">As soon as the payment lands, validity is extended and a GST invoice PDF is delivered on WhatsApp instantly.</p>
                                <ul class="mt-5 space-y-2 text-xs sm:text-[13px] text-on-surface">
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Instant renewal</li>
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Auto-renew validity</li>
                                    <li class="flex gap-2.5"><span class="material-symbols-outlined text-primary text-base flex-shrink-0" aria-hidden="true">check_circle</span> Compliant GST PDF</li>
                                </ul>
                            </div>
                        </div>
                    </article>
                </div>
            </div>

            {{-- Revenue calculator --}}
            <div class="paper-card p-6 sm:p-10 reveal"
                x-data="{ gymMembers: 350, selectedPreset: 350, setPreset(v) { this.selectedPreset = v; this.gymMembers = v }, get extraRevenue() { return '₹' + (this.gymMembers * 140).toLocaleString('en-IN') }, get annualRevenue() { return '₹' + (this.gymMembers * 140 * 12).toLocaleString('en-IN') }, get hoursSaved() { return Math.round(this.gymMembers * 0.08) + ' hrs' }, get callsEliminated() { return (this.gymMembers * 3) + ' calls' } }">
                <div class="grid lg:grid-cols-12 gap-8 lg:gap-12 items-center">
                    <div class="lg:col-span-6 space-y-6">
                        <h3 class="font-headline font-bold text-2xl sm:text-3xl text-on-surface">Calculate your gym's monthly growth.</h3>
                        <p class="text-on-surface-variant text-sm leading-relaxed">Pick your gym size or drag the slider. These are illustrative estimates, not a guarantee.</p>
                        <div class="space-y-2"><div class="text-xs font-bold uppercase tracking-widest text-on-surface-variant">Quick presets</div><div class="grid grid-cols-4 gap-2">
                            <button type="button" @click="setPreset(150)" :class="selectedPreset === 150 ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="p-2 rounded-2xl border border-outline text-xs cursor-pointer text-center">150 <span class="text-[10px] block opacity-75">Studio</span></button>
                            <button type="button" @click="setPreset(350)" :class="selectedPreset === 350 ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="p-2 rounded-2xl border border-outline text-xs cursor-pointer text-center">350 <span class="text-[10px] block opacity-75">Medium</span></button>
                            <button type="button" @click="setPreset(750)" :class="selectedPreset === 750 ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="p-2 rounded-2xl border border-outline text-xs cursor-pointer text-center">750 <span class="text-[10px] block opacity-75">Large</span></button>
                            <button type="button" @click="setPreset(1200)" :class="selectedPreset === 1200 ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="p-2 rounded-2xl border border-outline text-xs cursor-pointer text-center">1200+ <span class="text-[10px] block opacity-75">Chain</span></button>
                        </div></div>
                        <div class="space-y-3 pt-2"><div class="flex justify-between items-center text-sm font-bold"><span class="text-on-surface-variant">Active members</span><span class="text-2xl font-headline font-bold text-primary tabular-nums" x-text="gymMembers + ' members'"></span></div><input type="range" min="50" max="1500" step="25" x-model="gymMembers" @input="selectedPreset = null" class="w-full h-2 rounded-full bg-outline accent-[#16351F] cursor-pointer" aria-label="Active member count" /><div class="flex justify-between text-[11px] text-on-surface-variant font-mono"><span>50</span><span>500</span><span>1500+</span></div></div>
                    </div>
                    <div class="lg:col-span-6 grid grid-cols-2 gap-3">
                        <div class="col-span-2 border border-outline rounded-2xl bg-primary-container/25 p-6 space-y-2"><div class="text-xs font-bold uppercase tracking-widest text-on-surface">Recovered dues per month</div><div class="font-headline font-bold text-3xl sm:text-5xl text-primary tabular-nums" x-text="extraRevenue"></div><div class="flex justify-between text-xs text-on-surface-variant pt-2 border-t border-outline/70"><span>Annual projected gain</span><span class="font-bold text-on-surface" x-text="annualRevenue + ' / year'"></span></div></div>
                        <div class="border border-outline rounded-2xl p-4 space-y-1 bg-white"><div class="text-[10px] font-bold uppercase tracking-widest text-on-surface-variant">Staff time saved</div><div class="text-2xl font-headline font-bold text-on-surface" x-text="hoursSaved + '/mo'"></div><p class="text-[10px] text-on-surface-variant">Zero manual register entry.</p></div>
                        <div class="border border-outline rounded-2xl p-4 space-y-1 bg-white"><div class="text-[10px] font-bold uppercase tracking-widest text-on-surface-variant">Manual calls cut</div><div class="text-2xl font-headline font-bold text-on-surface" x-text="callsEliminated"></div><p class="text-[10px] text-on-surface-variant">Automated WhatsApp delivery.</p></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 7 · Core modules — asymmetric bento --}}
    <section id="core-features" class="py-16 sm:py-24 bg-white">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="max-w-3xl reveal"><h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Built for the way Indian gyms actually run.</h2><p class="mt-4 text-on-surface-variant text-sm sm:text-base leading-relaxed">Everything you need to run, scale and automate your fitness centre from day one.</p></div>
            <div class="mt-10 grid md:grid-cols-2 lg:grid-cols-6 gap-4">
                <div id="crm-integration" class="paper-card md:col-span-2 lg:col-span-4 lg:row-span-2 p-6 sm:p-8 flex flex-col justify-between reveal">
                    <div class="flex items-start justify-between gap-4"><span class="text-xs font-bold text-primary">FEATURE 01</span><span class="w-11 h-11 rounded-2xl bg-primary-container/25 text-primary flex items-center justify-center"><span class="material-symbols-outlined text-2xl" aria-hidden="true">filter_alt</span></span></div>
                    <div class="py-8"><h3 class="font-headline font-bold text-2xl sm:text-3xl text-on-surface">Meta &amp; social lead CRM</h3><p class="mt-3 text-on-surface-variant text-sm leading-relaxed max-w-[52ch]">Automatically capture leads from Instagram and Facebook ads and pipe them into your sales pipeline without manual data entry.</p><ul class="mt-5 grid sm:grid-cols-2 gap-2 text-xs text-on-surface-variant"><li class="flex gap-2"><span class="material-symbols-outlined text-primary text-base" aria-hidden="true">check</span> Instant Meta ads lead sync</li><li class="flex gap-2"><span class="material-symbols-outlined text-primary text-base" aria-hidden="true">check</span> Automated WhatsApp welcome</li><li class="flex gap-2"><span class="material-symbols-outlined text-primary text-base" aria-hidden="true">check</span> Follow-up &amp; trial booking</li><li class="flex gap-2"><span class="material-symbols-outlined text-primary text-base" aria-hidden="true">check</span> Lead scoring &amp; pipeline</li></ul></div>
                    <div class="pt-4 border-t border-outline text-xs font-bold text-primary flex justify-between"><span>From click to walk-in</span><span aria-hidden="true">→</span></div>
                </div>
                <div id="attendance-tracking" class="paper-card md:col-span-1 lg:col-span-2 p-6 sm:p-8 flex flex-col justify-between reveal" style="--reveal-delay:80ms;">
                    <div class="flex items-start justify-between"><span class="text-xs font-bold text-primary">FEATURE 02</span><span class="w-10 h-10 rounded-2xl bg-primary-container/25 text-primary flex items-center justify-center"><span class="material-symbols-outlined text-xl" aria-hidden="true">fingerprint</span></span></div>
                    <div class="py-6"><h3 class="font-headline font-bold text-xl text-on-surface">Biometric &amp; QR attendance</h3><p class="mt-2 text-on-surface-variant text-sm leading-relaxed">Contactless check-ins, peak-hour tracking and automatic inactivity alerts.</p></div>
                    <div class="pt-4 border-t border-outline text-xs font-bold text-primary flex justify-between"><span>Attendance sync</span><span aria-hidden="true">→</span></div>
                </div>
                <div class="paper-card md:col-span-1 lg:col-span-2 p-6 sm:p-8 flex flex-col justify-between reveal" style="--reveal-delay:160ms;">
                    <div class="flex items-start justify-between"><span class="text-xs font-bold text-primary">FEATURE 03</span><span class="w-10 h-10 rounded-2xl bg-primary-container/25 text-primary flex items-center justify-center"><span class="material-symbols-outlined text-xl" aria-hidden="true">mark_chat_read</span></span></div>
                    <div class="py-6"><h3 class="font-headline font-bold text-xl text-on-surface">WhatsApp billing</h3><p class="mt-2 text-on-surface-variant text-sm leading-relaxed">Expiry warnings, receipts and UPI links on official WhatsApp. No awkward calls.</p></div>
                    <div class="pt-4 border-t border-outline text-xs font-bold text-primary flex justify-between"><span>Payment automation</span><span aria-hidden="true">→</span></div>
                </div>
                <div id="user-management" class="paper-card md:col-span-1 lg:col-span-2 p-6 sm:p-8 flex flex-col justify-between reveal">
                    <div class="flex items-start justify-between"><span class="text-xs font-bold text-primary">FEATURE 04</span><span class="w-10 h-10 rounded-2xl bg-primary-container/25 text-primary flex items-center justify-center"><span class="material-symbols-outlined text-xl" aria-hidden="true">badge</span></span></div>
                    <div class="py-6"><h3 class="font-headline font-bold text-xl text-on-surface">Role-based staff access</h3><p class="mt-2 text-on-surface-variant text-sm leading-relaxed">Dedicated dashboards for owners, managers, trainers and receptionists.</p></div>
                    <div class="pt-4 border-t border-outline text-xs font-bold text-primary flex justify-between"><span>Role hierarchy</span><span aria-hidden="true">→</span></div>
                </div>
                <div id="multi-location" class="paper-card md:col-span-1 lg:col-span-2 p-6 sm:p-8 flex flex-col justify-between reveal" style="--reveal-delay:80ms;">
                    <div class="flex items-start justify-between"><span class="text-xs font-bold text-primary">FEATURE 05</span><span class="w-10 h-10 rounded-2xl bg-primary-container/25 text-primary flex items-center justify-center"><span class="material-symbols-outlined text-xl" aria-hidden="true">store</span></span></div>
                    <div class="py-6"><h3 class="font-headline font-bold text-xl text-on-surface">Multi-branch control</h3><p class="mt-2 text-on-surface-variant text-sm leading-relaxed">Run one gym or fifty from a unified owner dashboard with branch P&amp;L.</p></div>
                    <div class="pt-4 border-t border-outline text-xs font-bold text-primary flex justify-between"><span>Scale confidently</span><span aria-hidden="true">→</span></div>
                </div>
                <div class="paper-card md:col-span-2 lg:col-span-2 p-6 sm:p-8 flex flex-col justify-between reveal" style="--reveal-delay:160ms;">
                    <div class="flex items-start justify-between"><span class="text-xs font-bold text-primary">FEATURE 06</span><span class="w-10 h-10 rounded-2xl bg-primary-container/25 text-primary flex items-center justify-center"><span class="material-symbols-outlined text-xl" aria-hidden="true">query_stats</span></span></div>
                    <div class="py-6"><h3 class="font-headline font-bold text-xl text-on-surface">Financial analytics</h3><p class="mt-2 text-on-surface-variant text-sm leading-relaxed">Retention, collections and profitability in one view. Export to Excel in a click.</p></div>
                    <div class="pt-4 border-t border-outline text-xs font-bold text-primary flex justify-between"><span>Business reports</span><span aria-hidden="true">→</span></div>
                </div>
            </div>
        </div>
    </section>

    {{-- 8 · Pricing --}}
    <section id="pricing" class="py-16 sm:py-24 bg-[#FBFAF6]">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="max-w-3xl reveal"><h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Simple, predictable rates.</h2><p class="mt-4 text-on-surface-variant text-sm sm:text-base">No hidden setup fees. No long-term lock-in. Cancel anytime.</p></div>
            <div class="mt-10 grid md:grid-cols-2 lg:grid-cols-3 gap-5 max-w-6xl mx-auto items-stretch">
                @foreach ($this->plans as $index => $plan)
                    @php $isFeatured = !empty($plan->badge) || $index === 1; @endphp
                    <div class="relative flex flex-col justify-between p-7 sm:p-8 {{ $isFeatured ? 'ink-plate text-white lg:-translate-y-2' : 'paper-card' }} group">
                        @if (!empty($plan->badge))
                            <span class="absolute -top-3.5 left-6 bg-primary-container text-on-primary-container px-3 py-1 rounded-full text-xs font-bold uppercase tracking-widest">{{ $plan->badge }}</span>
                        @endif
                        <div class="space-y-5">
                            <div><h3 class="font-headline font-bold text-2xl {{ $isFeatured ? 'text-white' : 'text-on-surface' }}">{{ $plan->name }}</h3><p class="mt-1 text-xs sm:text-sm leading-relaxed min-h-[40px] {{ $isFeatured ? 'text-white/70' : 'text-on-surface-variant' }}">{{ $plan->brief_description }}</p></div>
                            <div class="pb-5 border-b {{ $isFeatured ? 'border-white/20' : 'border-outline' }}">
                                @if ($plan->isFree())
                                    <div class="flex items-baseline gap-1"><span class="font-headline font-bold text-4xl sm:text-5xl {{ $isFeatured ? 'text-white' : 'text-on-surface' }}">Free</span><span class="text-xs {{ $isFeatured ? 'text-white/60' : 'text-on-surface-variant' }}">/Forever</span></div>
                                @else
                                    <div class="flex items-baseline gap-1"><span class="font-headline font-bold text-4xl sm:text-5xl {{ $isFeatured ? 'text-white' : 'text-on-surface' }}">{{ $plan->currency->getSymbol() }}{{ number_format($plan->price_yearly) }}</span><span class="text-xs {{ $isFeatured ? 'text-white/60' : 'text-on-surface-variant' }}">/Year</span></div>
                                @endif
                                @if ($plan->hasTrial())
                                    <div class="mt-2 text-xs font-bold inline-flex items-center gap-1 {{ $isFeatured ? 'text-primary-container' : 'text-primary' }}"><span class="material-symbols-outlined text-sm" aria-hidden="true">verified</span>{{ $plan->trial_days }} days risk-free trial</div>
                                @endif
                            </div>
                            <div class="space-y-3"><div class="text-xs font-bold uppercase tracking-widest {{ $isFeatured ? 'text-white/70' : 'text-on-surface' }}">Included features</div><ul class="space-y-2.5 text-xs sm:text-sm">
                                @foreach ($plan->features as $feature)
                                    <li class="flex items-start gap-2.5"><span class="material-symbols-outlined text-base flex-shrink-0 mt-0.5 {{ $isFeatured ? 'text-primary-container' : 'text-primary' }}" aria-hidden="true">check_circle</span><span class="leading-snug {{ $isFeatured ? 'text-white/85' : 'text-on-surface-variant' }}">{!! $feature->brief_description !!}</span></li>
                                @endforeach
                            </ul></div>
                        </div>
                        <div class="pt-7 mt-7 border-t {{ $isFeatured ? 'border-white/20' : 'border-outline' }}">
                            <button wire:click="selectPlan({{ $plan->id }})" class="cursor-pointer w-full py-4 rounded-full font-headline font-bold text-sm sm:text-base uppercase tracking-wider transition-colors {{ $isFeatured ? 'bg-primary-container text-on-primary-container hover:bg-primary-fixed-dim' : 'bg-primary text-white hover:bg-primary-dim' }}">
                                <span wire:loading.remove wire:target="selectPlan({{ $plan->id }})">{{ $plan->hasTrial() ? 'Start free trial' : ($plan->isFree() ? 'Get started free' : 'Choose ' . $plan->name) }}</span>
                                <x-loading-icon target="selectPlan({{ $plan->id }})" variant="text" name="Loading" />
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
            @if ($this->enterprisePlans->count() > 0)
                <div class="mt-12 max-w-5xl mx-auto">
                    @foreach ($this->enterprisePlans as $enterprisePlan)
                        <div class="paper-card p-7 sm:p-10 lg:p-12">
                            <div class="grid lg:grid-cols-12 gap-8 items-center">
                                <div class="lg:col-span-8 space-y-4"><h3 class="font-headline font-bold text-2xl sm:text-3xl text-on-surface">{{ $enterprisePlan->name }}</h3><div class="text-on-surface-variant text-sm sm:text-base leading-relaxed">{!! $enterprisePlan->description ?? $enterprisePlan->brief_description !!}</div>
                                    @if ($enterprisePlan->features->count() > 0)<div class="grid sm:grid-cols-2 gap-3 pt-2">@foreach ($enterprisePlan->features as $feature)<div class="flex items-center gap-2 text-xs sm:text-sm text-on-surface"><span class="material-symbols-outlined text-primary text-base" aria-hidden="true">verified</span><span>{!! $feature->brief_description !!}</span></div>@endforeach</div>@endif
                                </div>
                                <div class="lg:col-span-4 flex flex-col items-center lg:items-end justify-center text-center lg:text-right space-y-4 pt-4 lg:pt-0"><div class="text-xs uppercase tracking-widest text-on-surface-variant font-bold">Custom multi-gym setup</div><div class="font-headline font-bold text-3xl text-on-surface">Tailored quote</div><a href="#contact" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 bg-primary-container text-on-primary-container px-8 py-4 rounded-full font-headline font-bold text-base uppercase tracking-wider hover:bg-primary-fixed-dim transition-colors">Talk to sales <span class="material-symbols-outlined text-lg" aria-hidden="true">call</span></a></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- 9 · FAQ --}}
    <section id="faq" class="py-16 sm:py-24 bg-white"
        x-data="{ activeAccordion: 1, searchQuery: '', activeCategory: 'all', allOpen: false,
            toggleAll() { this.allOpen = !this.allOpen; this.activeAccordion = this.allOpen ? 'all' : null },
            isOpen(id) { return this.activeAccordion === 'all' || this.activeAccordion === id },
            toggle(id) { if (this.activeAccordion === 'all') { this.activeAccordion = id } else { this.activeAccordion = this.activeAccordion === id ? null : id } this.allOpen = (this.activeAccordion === 'all') },
            matches(category, title, body) { const c = this.activeCategory === 'all' || this.activeCategory === category; const q = this.searchQuery.trim().toLowerCase(); return c && (q === '' || title.toLowerCase().includes(q) || body.toLowerCase().includes(q)); } }">
        <div class="container mx-auto px-4 sm:px-6 max-w-5xl space-y-9">
            <div class="max-w-3xl reveal"><h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Questions, answered.</h2><p class="mt-4 text-on-surface-variant text-sm sm:text-base">Everything you need to know about setting up, automating and scaling your gym.</p></div>
            <div class="paper-card p-4 sm:p-6 space-y-4 max-w-4xl mx-auto">
                <div class="relative"><span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant text-xl pointer-events-none" aria-hidden="true">search</span><input type="text" x-model="searchQuery" placeholder="Search questions — WhatsApp, biometric, Excel, pricing..." class="w-full pl-12 pr-10 py-3.5 rounded-2xl bg-surface-container border border-outline focus:border-primary text-sm text-on-surface placeholder:text-on-surface-variant outline-none" /><button type="button" x-show="searchQuery.length > 0" @click="searchQuery = ''" class="material-symbols-outlined absolute right-3.5 top-1/2 -translate-y-1/2 text-on-surface-variant hover:text-primary text-lg cursor-pointer" aria-label="Clear search">cancel</button></div>
                <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-outline">
                    <div class="flex flex-wrap gap-1.5">
                        <button type="button" @click="activeCategory = 'all'" :class="activeCategory === 'all' ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border border-outline cursor-pointer">All questions</button>
                        <button type="button" @click="activeCategory = 'whatsapp'" :class="activeCategory === 'whatsapp' ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border border-outline cursor-pointer">WhatsApp &amp; billing</button>
                        <button type="button" @click="activeCategory = 'hardware'" :class="activeCategory === 'hardware' ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border border-outline cursor-pointer">Biometric hardware</button>
                        <button type="button" @click="activeCategory = 'migration'" :class="activeCategory === 'migration' ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border border-outline cursor-pointer">Excel &amp; security</button>
                        <button type="button" @click="activeCategory = 'multigym'" :class="activeCategory === 'multigym' ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border border-outline cursor-pointer">Multi-branch</button>
                    </div>
                    <button type="button" @click="toggleAll" class="text-xs font-bold uppercase tracking-wider text-on-surface-variant hover:text-primary cursor-pointer flex items-center gap-1"><span class="material-symbols-outlined text-base" x-text="allOpen ? 'unfold_less' : 'unfold_more'" aria-hidden="true"></span><span x-text="allOpen ? 'Collapse all' : 'Expand all'"></span></button>
                </div>
            </div>
            <div class="space-y-3 max-w-4xl mx-auto">
                <div x-show="matches('trial', 'How does the 14-day free trial work?', 'unrestricted access all features 14 days no credit card')" class="paper-card" :class="isOpen(1) ? '!border-primary' : ''" x-data="{ feedback: null }">
                    <button @click="toggle(1)" :aria-expanded="String(isOpen(1))" type="button" class="w-full p-5 sm:p-6 text-left flex items-center justify-between gap-4 cursor-pointer"><span class="flex items-center gap-3"><span class="w-8 h-8 rounded-full bg-primary-container/25 text-primary flex items-center justify-center text-xs font-bold flex-shrink-0">01</span><span class="font-headline font-bold text-sm sm:text-base text-on-surface">How does the 14-day free trial work?</span></span><span class="material-symbols-outlined text-2xl transition-transform duration-300" :class="isOpen(1) ? 'rotate-180 text-primary' : ''" aria-hidden="true">expand_more</span></button>
                    <div x-show="isOpen(1)" x-cloak class="px-6 pb-6 pt-1 text-sm text-on-surface-variant leading-relaxed border-t border-outline space-y-3"><p>You get <strong>100% unrestricted access</strong> to every feature for 14 full days. There is <strong>no credit card or upfront payment required</strong>.</p><div class="flex items-center justify-between pt-2 text-xs border-t border-outline"><span class="inline-flex items-center gap-1.5 text-primary font-bold"><span class="material-symbols-outlined text-sm" aria-hidden="true">verified</span> Risk-free onboarding</span><span class="flex items-center gap-2">Was this helpful? <button type="button" @click="feedback = 'yes'" :class="feedback === 'yes' ? 'text-primary font-bold' : ''" class="cursor-pointer">Yes</button> · <button type="button" @click="feedback = 'no'" :class="feedback === 'no' ? 'text-error font-bold' : ''" class="cursor-pointer">No</button> <span x-show="feedback" class="text-primary text-[11px]">Thanks!</span></span></div></div>
                </div>
                <div x-show="matches('whatsapp', 'How does WhatsApp automated payment reminders and UPI collection work?', 'official WhatsApp Business API reminders UPI QR GST receipt')" class="paper-card" :class="isOpen(2) ? '!border-primary' : ''" x-data="{ feedback: null }">
                    <button @click="toggle(2)" :aria-expanded="String(isOpen(2))" type="button" class="w-full p-5 sm:p-6 text-left flex items-center justify-between gap-4 cursor-pointer"><span class="flex items-center gap-3"><span class="w-8 h-8 rounded-full bg-primary-container/25 text-primary flex items-center justify-center text-xs font-bold flex-shrink-0">02</span><span class="font-headline font-bold text-sm sm:text-base text-on-surface">How do WhatsApp reminders and UPI collection work?</span></span><span class="material-symbols-outlined text-2xl transition-transform duration-300" :class="isOpen(2) ? 'rotate-180 text-primary' : ''" aria-hidden="true">expand_more</span></button>
                    <div x-show="isOpen(2)" x-cloak class="px-6 pb-6 pt-1 text-sm text-on-surface-variant leading-relaxed border-t border-outline space-y-3"><p>FluxFitness tracks expiration dates and sends polite reminders <strong>3 days and 1 day prior</strong>, embedded with a dynamic UPI QR code. When members pay, validity renews in real time and a GST receipt is pushed back instantly.</p><div class="flex items-center justify-between pt-2 text-xs border-t border-outline"><span class="inline-flex items-center gap-1.5 text-primary font-bold"><span class="material-symbols-outlined text-sm" aria-hidden="true">trending_up</span> Automated fee recovery</span><span class="flex items-center gap-2">Was this helpful? <button type="button" @click="feedback = 'yes'" :class="feedback === 'yes' ? 'text-primary font-bold' : ''" class="cursor-pointer">Yes</button> · <button type="button" @click="feedback = 'no'" :class="feedback === 'no' ? 'text-error font-bold' : ''" class="cursor-pointer">No</button> <span x-show="feedback" class="text-primary text-[11px]">Thanks!</span></span></div></div>
                </div>
                <div x-show="matches('hardware', 'Does FluxFitness support Biometric fingerprint, face recognition & turnstile gates?', 'biometric fingerprint RFID facial recognition QR scanners')" class="paper-card" :class="isOpen(3) ? '!border-primary' : ''" x-data="{ feedback: null }">
                    <button @click="toggle(3)" :aria-expanded="String(isOpen(3))" type="button" class="w-full p-5 sm:p-6 text-left flex items-center justify-between gap-4 cursor-pointer"><span class="flex items-center gap-3"><span class="w-8 h-8 rounded-full bg-primary-container/25 text-primary flex items-center justify-center text-xs font-bold flex-shrink-0">03</span><span class="font-headline font-bold text-sm sm:text-base text-on-surface">Does it connect with biometric &amp; face turnstile gates?</span></span><span class="material-symbols-outlined text-2xl transition-transform duration-300" :class="isOpen(3) ? 'rotate-180 text-primary' : ''" aria-hidden="true">expand_more</span></button>
                    <div x-show="isOpen(3)" x-cloak class="px-6 pb-6 pt-1 text-sm text-on-surface-variant leading-relaxed border-t border-outline space-y-3"><p>Yes. FluxFitness integrates with popular biometric brands (such as eSSL, Realtime, ZKTeco and Hikvision) as well as turnstile tripod gates. When an expired member checks in, the turnstile denies entry and sends a payment prompt to their phone.</p><div class="flex items-center justify-between pt-2 text-xs border-t border-outline"><span class="inline-flex items-center gap-1.5 text-primary font-bold"><span class="material-symbols-outlined text-sm" aria-hidden="true">sensors</span> Hardware-synced access</span><span class="flex items-center gap-2">Was this helpful? <button type="button" @click="feedback = 'yes'" :class="feedback === 'yes' ? 'text-primary font-bold' : ''" class="cursor-pointer">Yes</button> · <button type="button" @click="feedback = 'no'" :class="feedback === 'no' ? 'text-error font-bold' : ''" class="cursor-pointer">No</button> <span x-show="feedback" class="text-primary text-[11px]">Thanks!</span></span></div></div>
                </div>
                <div x-show="matches('migration', 'Can we import our existing members from Excel or previous software?', 'CSV Excel sheet migration within 24 hours free')" class="paper-card" :class="isOpen(4) ? '!border-primary' : ''" x-data="{ feedback: null }">
                    <button @click="toggle(4)" :aria-expanded="String(isOpen(4))" type="button" class="w-full p-5 sm:p-6 text-left flex items-center justify-between gap-4 cursor-pointer"><span class="flex items-center gap-3"><span class="w-8 h-8 rounded-full bg-primary-container/25 text-primary flex items-center justify-center text-xs font-bold flex-shrink-0">04</span><span class="font-headline font-bold text-sm sm:text-base text-on-surface">Can we import members from Excel or other software?</span></span><span class="material-symbols-outlined text-2xl transition-transform duration-300" :class="isOpen(4) ? 'rotate-180 text-primary' : ''" aria-hidden="true">expand_more</span></button>
                    <div x-show="isOpen(4)" x-cloak class="px-6 pb-6 pt-1 text-sm text-on-surface-variant leading-relaxed border-t border-outline space-y-3"><p>Absolutely. Use the built-in Excel/CSV importer or send your spreadsheets to our onboarding specialist on WhatsApp. We map past payment history, active membership dates and remaining dues within <strong>24 hours at zero additional cost</strong>.</p><div class="flex items-center justify-between pt-2 text-xs border-t border-outline"><span class="inline-flex items-center gap-1.5 text-primary font-bold"><span class="material-symbols-outlined text-sm" aria-hidden="true">flash_on</span> Free 24-hour migration</span><span class="flex items-center gap-2">Was this helpful? <button type="button" @click="feedback = 'yes'" :class="feedback === 'yes' ? 'text-primary font-bold' : ''" class="cursor-pointer">Yes</button> · <button type="button" @click="feedback = 'no'" :class="feedback === 'no' ? 'text-error font-bold' : ''" class="cursor-pointer">No</button> <span x-show="feedback" class="text-primary text-[11px]">Thanks!</span></span></div></div>
                </div>
                <div x-show="matches('multigym', 'Can I manage multiple gym branches under one account?', 'multi-tenant switch branches consolidated financial health staff performance')" class="paper-card" :class="isOpen(5) ? '!border-primary' : ''" x-data="{ feedback: null }">
                    <button @click="toggle(5)" :aria-expanded="String(isOpen(5))" type="button" class="w-full p-5 sm:p-6 text-left flex items-center justify-between gap-4 cursor-pointer"><span class="flex items-center gap-3"><span class="w-8 h-8 rounded-full bg-primary-container/25 text-primary flex items-center justify-center text-xs font-bold flex-shrink-0">05</span><span class="font-headline font-bold text-sm sm:text-base text-on-surface">Can I manage multiple branches under one account?</span></span><span class="material-symbols-outlined text-2xl transition-transform duration-300" :class="isOpen(5) ? 'rotate-180 text-primary' : ''" aria-hidden="true">expand_more</span></button>
                    <div x-show="isOpen(5)" x-cloak class="px-6 pb-6 pt-1 text-sm text-on-surface-variant leading-relaxed border-t border-outline space-y-3"><p>Yes. Owners monitor individual branch revenue, comparative attendance and staff performance from a central desk, and configure <strong>cross-branch roaming passes</strong> so VIP members can train at any location.</p><div class="flex items-center justify-between pt-2 text-xs border-t border-outline"><span class="inline-flex items-center gap-1.5 text-primary font-bold"><span class="material-symbols-outlined text-sm" aria-hidden="true">domain</span> Centralised multi-gym desk</span><span class="flex items-center gap-2">Was this helpful? <button type="button" @click="feedback = 'yes'" :class="feedback === 'yes' ? 'text-primary font-bold' : ''" class="cursor-pointer">Yes</button> · <button type="button" @click="feedback = 'no'" :class="feedback === 'no' ? 'text-error font-bold' : ''" class="cursor-pointer">No</button> <span x-show="feedback" class="text-primary text-[11px]">Thanks!</span></span></div></div>
                </div>
                <div x-show="matches('migration', 'Is my gym member data safe from staff or ex-trainers stealing contacts?', 'role-based permissions phone number masking export rights')" class="paper-card" :class="isOpen(6) ? '!border-primary' : ''" x-data="{ feedback: null }">
                    <button @click="toggle(6)" :aria-expanded="String(isOpen(6))" type="button" class="w-full p-5 sm:p-6 text-left flex items-center justify-between gap-4 cursor-pointer"><span class="flex items-center gap-3"><span class="w-8 h-8 rounded-full bg-primary-container/25 text-primary flex items-center justify-center text-xs font-bold flex-shrink-0">06</span><span class="font-headline font-bold text-sm sm:text-base text-on-surface">Is my member directory safe from staff stealing numbers?</span></span><span class="material-symbols-outlined text-2xl transition-transform duration-300" :class="isOpen(6) ? 'rotate-180 text-primary' : ''" aria-hidden="true">expand_more</span></button>
                    <div x-show="isOpen(6)" x-cloak class="px-6 pb-6 pt-1 text-sm text-on-surface-variant leading-relaxed border-t border-outline space-y-3"><p>Yes. FluxFitness provides <strong>phone number masking</strong> and disables bulk Excel export rights for trainers and desk staff. Only the verified gym owner or super admin holds export and financial visibility rights.</p><div class="flex items-center justify-between pt-2 text-xs border-t border-outline"><span class="inline-flex items-center gap-1.5 text-primary font-bold"><span class="material-symbols-outlined text-sm" aria-hidden="true">security</span> Role-based privacy</span><span class="flex items-center gap-2">Was this helpful? <button type="button" @click="feedback = 'yes'" :class="feedback === 'yes' ? 'text-primary font-bold' : ''" class="cursor-pointer">Yes</button> · <button type="button" @click="feedback = 'no'" :class="feedback === 'no' ? 'text-error font-bold' : ''" class="cursor-pointer">No</button> <span x-show="feedback" class="text-primary text-[11px]">Thanks!</span></span></div></div>
                </div>
            </div>
            <div class="paper-card p-6 sm:p-8 max-w-4xl mx-auto flex flex-col md:flex-row items-center justify-between gap-6">
                <div class="space-y-2 text-center md:text-left"><h3 class="font-headline font-bold text-xl sm:text-2xl text-on-surface">Still have a question about your setup?</h3><p class="text-on-surface-variant text-xs sm:text-sm">Our specialists answer on WhatsApp within two minutes.</p></div>
                <div class="flex flex-wrap items-center justify-center gap-3">
                    <a href="https://wa.me/{{ config('app.contact_whatsapp', '919265098227') }}?text=Hi%20FluxFitness%20Team%2C%20I%20have%20a%20question%20about%20biometric%20setup" target="_blank" rel="noopener" class="px-5 py-3 bg-primary-container text-on-primary-container rounded-full font-headline font-bold text-xs sm:text-sm uppercase tracking-wider flex items-center gap-2 hover:bg-primary-fixed-dim transition-colors cursor-pointer"><span class="material-symbols-outlined text-lg" aria-hidden="true">chat</span> Chat on WhatsApp</a>
                    <a href="{{ route('request-demo') }}" class="px-5 py-3 bg-white border border-outline text-primary rounded-full font-headline font-bold text-xs sm:text-sm uppercase tracking-wider hover:border-primary transition-colors cursor-pointer">Book a live demo</a>
                </div>
            </div>
        </div>
    </section>

    {{-- 10 · Contact --}}
    <section id="contact" class="py-16 sm:py-24 bg-[#FBFAF6]"
        x-data="{ activeTab: 'whatsapp', selectedTopic: 'pricing', gymName: '', customMsg: '',
            get topicText() { switch (this.selectedTopic) { case 'pricing': return 'Plan Pricing & Special Offers'; case 'biometric': return 'Biometric Machine & Gate Setup'; case 'migration': return 'Free Excel Data Migration'; case 'multigym': return 'Multi-Branch Franchise Setup'; default: return 'General Gym Inquiry'; } },
            get generatedWhatsAppUrl() { const base = 'https://wa.me/{{ config('app.contact_whatsapp', '919265098227') }}?text='; let msg = 'Hi FluxFitness Team! 👋\n'; if (this.gymName.trim()) msg += 'I am from ' + this.gymName.trim() + '.\n'; msg += 'I want to inquire about: ' + this.topicText + '.'; if (this.customMsg.trim()) msg += '\nNote: ' + this.customMsg.trim(); return base + encodeURIComponent(msg); } }">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl space-y-12">
            <div class="max-w-3xl reveal"><h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Let's talk about your gym's growth.</h2><p class="mt-4 text-on-surface-variant text-sm sm:text-base">Whether you need a live demo, multi-branch pricing or biometric hardware advice, our Indian support team is ready.</p></div>
            <div class="grid lg:grid-cols-12 gap-8 lg:gap-12 items-start max-w-6xl mx-auto">
                <div class="lg:col-span-5 space-y-6">
                    <div class="paper-card p-6 space-y-4">
                        <div class="flex items-center justify-between"><span class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-primary"><span class="w-2.5 h-2.5 rounded-full bg-primary-container live-dot" aria-hidden="true"></span> Support desk active now</span><span class="px-2.5 py-0.5 rounded-full bg-surface-container text-[10px] font-bold text-on-surface-variant">Mon–Sat</span></div>
                        <h3 class="font-headline font-bold text-xl text-on-surface">Instant WhatsApp &amp; phone assistance</h3>
                        <p class="text-on-surface-variant text-xs leading-relaxed">No automated IVR loops. Talk directly with specialists who understand Indian gym workflows.</p>
                        <div class="pt-2 flex items-center gap-4 text-xs text-on-surface-variant border-t border-outline"><span class="inline-flex items-center gap-1.5 text-primary font-bold"><span class="material-symbols-outlined text-sm" aria-hidden="true">bolt</span> Under 2 minutes</span><span>•</span><span class="inline-flex items-center gap-1.5 text-primary font-bold"><span class="material-symbols-outlined text-sm" aria-hidden="true">translate</span> Hindi &amp; English</span></div>
                    </div>
                    <div class="space-y-3">
                        <a href="https://wa.me/{{ config('app.contact_whatsapp', '919265098227') }}?text=Hi%20FluxFitness%20Team%2C%20I%20would%20like%20to%20know%20more%20about%20FluxFitness%20software" target="_blank" rel="noopener" class="paper-card p-4 flex items-center justify-between group"><span class="flex items-center gap-3.5"><span class="w-11 h-11 rounded-2xl bg-primary-container/25 flex items-center justify-center group-hover:scale-110 transition-transform"><span class="material-symbols-outlined text-2xl text-primary" aria-hidden="true">chat</span></span><span><span class="block text-xs text-on-surface-variant uppercase font-bold tracking-wider">Official WhatsApp</span><span class="block font-headline font-bold text-sm text-on-surface">{{ config('app.contact_phone', '+91 92650 98227') }}</span></span></span><span class="material-symbols-outlined text-on-surface-variant group-hover:text-primary group-hover:translate-x-1 transition-all" aria-hidden="true">arrow_forward</span></a>
                        <a href="tel:{{ config('app.contact_phone', '+919265098227') }}" class="paper-card p-4 flex items-center justify-between group"><span class="flex items-center gap-3.5"><span class="w-11 h-11 rounded-2xl bg-primary-container/25 flex items-center justify-center group-hover:scale-110 transition-transform"><span class="material-symbols-outlined text-2xl text-primary" aria-hidden="true">call</span></span><span><span class="block text-xs text-on-surface-variant uppercase font-bold tracking-wider">Direct sales line</span><span class="block font-headline font-bold text-sm text-on-surface">{{ config('app.contact_phone', '+91 92650 98227') }}</span></span></span><span class="material-symbols-outlined text-on-surface-variant group-hover:text-primary group-hover:translate-x-1 transition-all" aria-hidden="true">arrow_forward</span></a>
                        <a href="mailto:{{ config('app.contact_email', 'contact.fluxfitness@gmail.com') }}" class="paper-card p-4 flex items-center justify-between group"><span class="flex items-center gap-3.5"><span class="w-11 h-11 rounded-2xl bg-primary-container/25 flex items-center justify-center group-hover:scale-110 transition-transform"><span class="material-symbols-outlined text-2xl text-primary" aria-hidden="true">mail</span></span><span><span class="block text-xs text-on-surface-variant uppercase font-bold tracking-wider">Email support</span><span class="block font-headline font-bold text-sm text-on-surface">{{ config('app.contact_email', 'contact.fluxfitness@gmail.com') }}</span></span></span><span class="material-symbols-outlined text-on-surface-variant group-hover:text-primary group-hover:translate-x-1 transition-all" aria-hidden="true">arrow_forward</span></a>
                    </div>
                </div>
                <div class="lg:col-span-7 paper-card p-6 sm:p-8 space-y-6">
                    <div class="flex items-center gap-2 border-b border-outline">
                        <button type="button" @click="activeTab = 'whatsapp'" :class="activeTab === 'whatsapp' ? 'bg-primary text-primary-container' : 'text-on-surface-variant'" class="flex-1 py-3 rounded-full text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer flex items-center justify-center gap-1.5"><span class="material-symbols-outlined text-base" aria-hidden="true">chat</span> Quick WhatsApp chat</button>
                        <button type="button" @click="activeTab = 'callback'" :class="activeTab === 'callback' ? 'bg-primary text-primary-container' : 'text-on-surface-variant'" class="flex-1 py-3 rounded-full text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer flex items-center justify-center gap-1.5"><span class="material-symbols-outlined text-base" aria-hidden="true">phone_callback</span> Request callback</button>
                    </div>
                    <div x-show="activeTab === 'whatsapp'" class="space-y-5">
                        <div class="space-y-2"><label class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">1. What do you need help with?</label><div class="grid grid-cols-2 gap-2">
                            <button type="button" @click="selectedTopic = 'pricing'" :class="selectedTopic === 'pricing' ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="p-2.5 rounded-2xl border border-outline text-left text-xs font-semibold cursor-pointer flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">sell</span> Plan pricing &amp; discount</button>
                            <button type="button" @click="selectedTopic = 'biometric'" :class="selectedTopic === 'biometric' ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="p-2.5 rounded-2xl border border-outline text-left text-xs font-semibold cursor-pointer flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">fingerprint</span> Biometric gate sync</button>
                            <button type="button" @click="selectedTopic = 'migration'" :class="selectedTopic === 'migration' ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="p-2.5 rounded-2xl border border-outline text-left text-xs font-semibold cursor-pointer flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">upload_file</span> Free Excel migration</button>
                            <button type="button" @click="selectedTopic = 'multigym'" :class="selectedTopic === 'multigym' ? 'bg-primary text-white' : 'bg-white text-on-surface-variant'" class="p-2.5 rounded-2xl border border-outline text-left text-xs font-semibold cursor-pointer flex items-center gap-2"><span class="material-symbols-outlined text-base" aria-hidden="true">domain</span> Multi-branch setup</button>
                        </div></div>
                        <div class="space-y-1.5"><label class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">2. Your gym name &amp; city (optional)</label><input type="text" x-model="gymName" placeholder="e.g. Iron Paradise Gym, Pune" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" /></div>
                        <div class="space-y-1.5"><label class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">3. Anything else? (optional)</label><input type="text" x-model="customMsg" placeholder="A short note for our team" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" /></div>
                        <div class="space-y-1.5"><div class="flex justify-between text-xs font-bold uppercase tracking-wider text-on-surface-variant"><span>Live WhatsApp preview</span><span class="text-primary text-[10px]">Ready to send</span></div><div class="border border-outline rounded-2xl p-4 space-y-2 bg-white"><div class="flex justify-between pb-1.5 border-b border-outline text-[11px] text-on-surface-variant"><span>To: <strong class="text-on-surface">FluxFitness support</strong></span><span class="text-primary font-bold">Online</span></div><div class="bg-surface-container rounded-xl p-3 text-xs text-on-surface space-y-1"><p>Hi FluxFitness Team!</p><p x-show="gymName.trim()" class="text-primary font-semibold" x-text="'I am from ' + gymName.trim() + '.'"></p><p>I want to inquire about: <strong x-text="topicText"></strong>.</p><p x-show="customMsg.trim()" x-text="customMsg"></p></div></div></div>
                        <a :href="generatedWhatsAppUrl" target="_blank" rel="noopener" class="w-full py-4 bg-primary-container text-on-primary-container rounded-full font-headline font-bold text-sm uppercase tracking-wider flex items-center justify-center gap-2 hover:bg-primary-fixed-dim transition-colors cursor-pointer"><span class="material-symbols-outlined text-xl" aria-hidden="true">send</span> Launch WhatsApp chat now</a>
                    </div>
                    <div x-show="activeTab === 'callback'" x-cloak class="space-y-4">
                        @if (! $callbackSuccess)
                            <form wire:submit="requestCallback" class="space-y-4">
                                <div class="space-y-1.5"><label class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">Your full name</label><input type="text" wire:model="callbackName" placeholder="e.g. Rahul Sharma" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" />@error('callbackName') <p class="text-xs text-error mt-1">{{ $message }}</p> @enderror</div>
                                <div class="space-y-1.5"><label class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">Mobile number <span class="text-error">*</span></label><input type="tel" wire:model="callbackPhone" placeholder="+91 98200 00000" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" />@error('callbackPhone') <p class="text-xs text-error mt-1">{{ $message }}</p> @enderror</div>
                                <div class="space-y-1.5"><label class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">Gym name &amp; approximate members (optional)</label><input type="text" wire:model="callbackGym" placeholder="e.g. FitZone Gym (300 members)" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" />@error('callbackGym') <p class="text-xs text-error mt-1">{{ $message }}</p> @enderror</div>
                                <button type="submit" wire:loading.attr="disabled" :disabled="$wire.callbackSubmitting" class="w-full py-4 bg-primary text-white rounded-full font-headline font-bold text-sm uppercase tracking-wider flex items-center justify-center gap-2 hover:bg-primary-dim transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                                    <span wire:loading.remove wire:target="requestCallback" class="flex items-center gap-2"><span class="material-symbols-outlined text-xl" aria-hidden="true">phone_in_talk</span> Request free callback</span>
                                    <span wire:loading.flex wire:target="requestCallback" class="flex items-center gap-2"><svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Submitting request...</span>
                                </button>
                                <p class="text-[11px] text-on-surface-variant text-center">By submitting you agree to receive a callback from our team. We respect your privacy.</p>
                            </form>
                        @else
                            <div class="border border-primary rounded-2xl p-6 text-center space-y-3 bg-primary-container/15"><span class="material-symbols-outlined text-primary text-4xl" aria-hidden="true">check_circle</span><h4 class="font-headline font-bold text-lg text-on-surface">Callback request received.</h4><p class="text-on-surface-variant text-xs">Our senior specialist will call you shortly during business hours.</p><button type="button" wire:click="resetCallback" wire:loading.attr="disabled" wire:target="resetCallback" class="text-xs text-primary font-bold hover:underline cursor-pointer disabled:opacity-60"><span wire:loading.remove wire:target="resetCallback">Submit another request</span><x-loading-icon target="resetCallback" variant="text" name="Resetting" class="w-3 h-3 text-primary" /></button></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 11 · Final CTA --}}
    <section class="py-14 sm:py-20 bg-white">
        <div class="container mx-auto px-4 sm:px-6 max-w-5xl">
            <div class="ink-plate p-8 sm:p-14 text-center space-y-6">
                <div class="space-y-4 max-w-2xl mx-auto"><h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-white text-balance">Ready to elevate your gym business?</h2><p class="text-white/70 text-sm sm:text-base lg:text-lg">Join gym owners who streamlined operations and boosted member retention with FluxFitness.</p></div>
                <div class="flex flex-col sm:flex-row gap-3 justify-center">
                    <button wire:click="startFreeTrial" wire:loading.attr="disabled" class="cursor-pointer w-full sm:w-auto bg-primary-container text-on-primary-container rounded-full font-headline font-bold text-sm sm:text-base px-8 py-4 uppercase tracking-wider hover:bg-primary-fixed-dim transition-colors"><span wire:loading.remove wire:target="startFreeTrial">Get started free</span><span wire:loading wire:target="startFreeTrial">Starting...</span></button>
                    <a href="{{ route('request-demo') }}" class="w-full sm:w-auto border border-white/40 text-white rounded-full font-headline font-bold text-sm sm:text-base px-7 py-4 uppercase tracking-wider hover:bg-white hover:text-primary transition-colors">Request a personalised demo</a>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-3 text-xs text-white/70 font-medium pt-2">
                    <span class="inline-flex items-center gap-1.5"><span class="material-symbols-outlined text-base text-primary-container" aria-hidden="true">bolt</span> Instant 2-minute setup</span>
                    <span class="inline-flex items-center gap-1.5"><span class="material-symbols-outlined text-base text-primary-container" aria-hidden="true">lock</span> 100% data isolation</span>
                    <span class="inline-flex items-center gap-1.5"><span class="material-symbols-outlined text-base text-primary-container" aria-hidden="true">flag</span> Built for Indian gyms</span>
                </div>
            </div>
        </div>
    </section>

    @push('meta')
        @verbatim
            <script type="application/ld+json">
            {
                "@context": "https://schema.org",
                "@type": "FAQPage",
                "mainEntity": [
                    {
                        "@type": "Question",
                        "name": "How does the 14-day free trial work?",
                        "acceptedAnswer": { "@type": "Answer", "text": "You get 100% unrestricted access to every feature (WhatsApp due chasers, biometric check-ins, multi-trainer commissions, and GST invoicing) for 14 full days. There is no credit card or upfront payment required." }
                    },
                    {
                        "@type": "Question",
                        "name": "How does WhatsApp automated payment reminders and UPI collection work?",
                        "acceptedAnswer": { "@type": "Answer", "text": "FluxFitness connects directly with verified WhatsApp messaging. The system tracks member expiration dates and automatically dispatches polite reminders 3 days and 1 day prior, embedded with a dynamic UPI QR code. When members pay, validity is renewed in real-time and a GST receipt is pushed back instantly." }
                    },
                    {
                        "@type": "Question",
                        "name": "Does FluxFitness connect with biometric fingerprint & face turnstile gates?",
                        "acceptedAnswer": { "@type": "Answer", "text": "Yes! FluxFitness integrates with popular biometric brands (such as eSSL, Realtime, ZKTeco, and Hikvision) as well as turnstile tripod gates. When an expired member checks in, the turnstile automatically denies entry and sends a payment prompt to their phone." }
                    },
                    {
                        "@type": "Question",
                        "name": "Can we import our existing members from Excel or previous software?",
                        "acceptedAnswer": { "@type": "Answer", "text": "Absolutely. You can use our built-in 1-click Excel/CSV importer, or send your spreadsheets to our dedicated onboarding specialist on WhatsApp. We map all past payment history, active membership dates, and remaining dues within 24 hours at zero additional cost." }
                    },
                    {
                        "@type": "Question",
                        "name": "Can I manage multiple gym branches under one owner account?",
                        "acceptedAnswer": { "@type": "Answer", "text": "Yes! Gym owners can monitor individual branch revenue, comparative attendance, and staff performance from a central master cockpit, and configure Cross-Branch Roaming Passes." }
                    },
                    {
                        "@type": "Question",
                        "name": "Is my member directory safe from staff stealing phone numbers?",
                        "acceptedAnswer": { "@type": "Answer", "text": "Yes. FluxFitness provides phone number masking and disables bulk Excel export rights for trainers and desk staff. Only the verified Gym Owner or Super Admin holds export and financial visibility rights." }
                    }
                ]
            }
            </script>
        @endverbatim
    @endpush

    @push('scripts')
        <script>
            (function () {
                const root = document.documentElement;
                root.classList.add('js');
                const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                const reveals = document.querySelectorAll('.reveal');
                if (reduce || !('IntersectionObserver' in window)) {
                    reveals.forEach((el) => el.classList.add('is-visible'));
                    return;
                }
                const observer = new IntersectionObserver((entries) => {
                    entries.forEach((entry) => {
                        if (entry.isIntersecting) { entry.target.classList.add('is-visible'); observer.unobserve(entry.target); }
                    });
                }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
                reveals.forEach((el) => observer.observe(el));
                const layers = [...document.querySelectorAll('[data-parallax]')];
                if (layers.length) {
                    let queued = false;
                    const update = () => {
                        const y = window.scrollY;
                        layers.forEach((layer) => {
                            const speed = parseFloat(layer.dataset.parallax) || 0;
                            layer.style.setProperty('--parallax-y', (y * speed).toFixed(1) + 'px');
                        });
                        queued = false;
                    };
                    window.addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(update); } }, { passive: true });
                    update();
                }
                // Per-card parallax for the member journey scenes: each card maps
                // its distance from the viewport centre to -1..1 in --journey-progress.
                const journeyCards = [...document.querySelectorAll('[data-journey-card]')];
                if (journeyCards.length) {
                    let journeyQueued = false;
                    const updateJourney = () => {
                        const vh = window.innerHeight || 1;
                        journeyCards.forEach((card) => {
                            const rect = card.getBoundingClientRect();
                            const progress = Math.max(-1, Math.min(1, (rect.top + rect.height / 2 - vh / 2) / vh));
                            card.style.setProperty('--journey-progress', progress.toFixed(3));
                        });
                        journeyQueued = false;
                    };
                    window.addEventListener('scroll', () => { if (!journeyQueued) { journeyQueued = true; requestAnimationFrame(updateJourney); } }, { passive: true });
                    window.addEventListener('resize', updateJourney, { passive: true });
                    updateJourney();
                }
            })();
        </script>
    @endpush
</div>
