<div>
    @livewire('toast')

    @php
        $railFeatures = [
            ['icon' => 'mark_chat_read', 'title' => 'WhatsApp Dues', 'sub' => 'Auto reminders · UPI links', 'tag' => 'Renewals on autopilot'],
            ['icon' => 'fingerprint', 'title' => 'Biometric Gate', 'sub' => 'Contactless check-ins', 'tag' => 'Active members only'],
            ['icon' => 'filter_alt', 'title' => 'Lead CRM', 'sub' => 'Meta & Instagram sync', 'tag' => 'Every ad click replied'],
            ['icon' => 'receipt_long', 'title' => 'GST Billing', 'sub' => 'One-click invoices', 'tag' => 'UPI & GST receipts'],
            ['icon' => 'store', 'title' => 'Multi-Branch', 'sub' => 'One owner view', 'tag' => 'Central sync'],
            ['icon' => 'badge', 'title' => 'Staff Roles', 'sub' => 'Scoped team access', 'tag' => 'Phone number masking'],
            ['icon' => 'account_balance_wallet', 'title' => 'Expense & Budget', 'sub' => 'Track every spend', 'tag' => 'Budget control'],
            ['icon' => 'query_stats', 'title' => 'AI Churn Signals', 'sub' => 'Risk & reporting', 'tag' => 'Act before expiry'],
        ];
        $journeySteps = [
            ['n' => 1, 'title' => 'Lead capture', 'sub' => 'Meta & WhatsApp sync', 'short' => 'Lead'],
            ['n' => 2, 'title' => 'Trial at the gate', 'sub' => 'QR & biometric check-in', 'short' => 'Gate'],
            ['n' => 3, 'title' => 'Due reminders', 'sub' => '3-day pre-expiry alert', 'short' => 'Dues'],
            ['n' => 4, 'title' => 'UPI & GST invoice', 'sub' => 'Renewal & tax bill', 'short' => 'Invoice'],
        ];
        $featureSteps = [
            [
                'num' => '01',
                'key' => 'leads',
                'label' => 'Acquisition',
                'title' => 'Lead CRM & Multi-Channel Sync',
                'summary' => 'Every inquiry from Meta, Instagram, IndiaMART, JustDial & WhatsApp lands automatically in one visual pipeline.',
                'bullets' => [
                    'Webhook sync across 6 marketing & portal channels',
                    '7-stage Kanban pipeline from New to Converted',
                    'Automated lead scoring & follow-up task alerts',
                    'Channel-wise conversion ROI analytics',
                ],
            ],
            [
                'num' => '02',
                'key' => 'access',
                'label' => 'Hardware & Access',
                'title' => 'Biometric & Rotating QR Gate Access',
                'summary' => 'Control turnstiles in real time. Active memberships unlock instantly; expired, frozen, or archived members are stopped.',
                'bullets' => [
                    'Works with eSSL, ZKTeco, Hikvision & Realtime (ADMS + webhook)',
                    'Rotating anti-proxy QR codes + optional GPS geofence check',
                    'DPDP/GDPR consent capture & cryptographic erasure',
                    'Live WebSocket floor occupancy counter',
                ],
            ],
            [
                'num' => '03',
                'key' => 'whatsapp',
                'label' => 'Retention',
                'title' => 'WhatsApp Renewals & Broadcasts',
                'summary' => 'Scheduled expiry reminders with one-tap Razorpay UPI links, auto GST PDF receipts, and segmented broadcasts.',
                'bullets' => [
                    'Official Meta Cloud API (WABA) & Twilio dual support',
                    'Automated T-7, T-3 & T-1 reminders with UPI links',
                    'Broadcast campaigns for expiring, inactive & VIP members',
                    'Prepaid credit wallet with Sent / Delivered / Read logs',
                ],
            ],
            [
                'num' => '04',
                'key' => 'billing',
                'label' => 'Finance',
                'title' => 'GST Invoicing & Split Payments',
                'summary' => 'Collect online via Razorpay or record cash, POS, and partial installments with instant branded GST PDF invoices.',
                'bullets' => [
                    'UPI, cards, NetBanking & wallets via Razorpay',
                    'Partial payments & installment plans with due alerts',
                    'Branded downloadable & printable GST PDF tax bills',
                    'Complete payment method reconciliation ledger',
                ],
            ],
            [
                'num' => '05',
                'key' => 'plans',
                'label' => 'Operations',
                'title' => 'Membership Plans & Freeze Engine',
                'summary' => 'Flexible plan tiers with peak/off-peak rules and automatic expiry extension whenever a member freezes their plan.',
                'bullets' => [
                    'Daily, monthly, quarterly, semi-annual & annual tiers',
                    'Fixed-date or manual freezes with auto-extended expiry',
                    'Gym-level min/max freeze caps to prevent leakage',
                    'Admission fees, discount codes & PT add-ons',
                ],
            ],
            [
                'num' => '06',
                'key' => 'members',
                'label' => 'Member Health',
                'title' => 'Member Profiles & Health Tracking',
                'summary' => 'Keep contact details, medical history, notes, lifecycle status & body measurement progress charts on one profile.',
                'bullets' => [
                    'Track weight, body fat, chest, waist, hips & biceps',
                    'Statuses: Active, Expiring, Expired, Frozen, Archived, Cancelled',
                    'Timeline of communications, upgrades & trainer notes',
                    'Fast bulk Excel/CSV import & permission-gated export',
                ],
            ],
            [
                'num' => '07',
                'key' => 'roles',
                'label' => 'Security',
                'title' => 'Staff Roles & Phone Masking',
                'summary' => 'Four dedicated portals with Spatie RBAC, member phone masking, bulk export locks & complete IP audit trails.',
                'bullets' => [
                    'Owner, Manager, Trainer & Receptionist portals',
                    'Mask member phone numbers from trainers & desk staff',
                    'Disable bulk Excel exports for non-owner roles',
                    'Login & sensitive action audit trails',
                ],
            ],
            [
                'num' => '08',
                'key' => 'expenses',
                'label' => 'Finance',
                'title' => 'Expense & Budget Management',
                'summary' => 'Log rent, salaries, utilities, maintenance & marketing with monthly or quarterly caps and automatic warning alerts.',
                'bullets' => [
                    'Hierarchical dynamic expense categories',
                    'Monthly & quarterly departmental budget caps',
                    'Automated alerts before crossing budget limits',
                    'Budgeted vs actual spend comparison reports',
                ],
            ],
            [
                'num' => '09',
                'key' => 'branches',
                'label' => 'Multi-Branch',
                'title' => 'Multi-Branch Control',
                'summary' => 'Manage multiple gym locations from one owner login with isolated data, comparisons & roaming passes.',
                'bullets' => [
                    'Seamless branch switching from unified credentials',
                    'Compare collections, attendance & renewals side by side',
                    'Cross-branch roaming passes for members',
                    'Strict tenant data isolation per branch',
                ],
            ],
            [
                'num' => '10',
                'key' => 'analytics',
                'label' => 'Analytics',
                'title' => 'Analytics & Custom Exports',
                'summary' => 'Track Gym Health Score, renewal forecasts, attendance density & KPI goals with high-resolution PDF/Excel exports.',
                'bullets' => [
                    'Composite Gym Health Score across retention & growth',
                    'Recurring revenue & renewal forecasting',
                    'KPI goal tracking with progress gauges',
                    'One-click PDF & Excel data exports',
                ],
            ],
            [
                'num' => '11',
                'key' => 'churn',
                'label' => 'Intelligence',
                'title' => 'AI Churn Prediction & Reports',
                'summary' => 'Spot at-risk members early from dropping visits and overdue dues — with scheduled email briefs & share links.',
                'bullets' => [
                    'AI & heuristic churn risk scoring from attendance drops',
                    'Early alerts for overdue balances & nearing expiry',
                    'Scheduled Daily, Weekly & Monthly email reports',
                    'Password-protected, time-expiring shareable links',
                ],
            ],
        ];
        $trustMetrics = [
            ['value' => '2,400+', 'label' => 'Active members'],
            ['value' => '4.9', 'label' => 'Owner rating', 'star' => true],
            ['value' => '99%', 'label' => 'WhatsApp delivery'],
        ];
        $businessTypes = [
            [
                'icon' => 'fitness_center',
                'title' => 'Strength & Commercial Gyms',
                'body' => 'High-volume memberships, biometric turnstiles and automated GST renewals built for busy front desks.',
                'tags' => ['Biometric & QR gates', 'GST invoices', 'WhatsApp dues'],
                'featured' => true,
            ],
            [
                'icon' => 'domain',
                'title' => 'Multi-Branch Fitness Chains',
                'body' => 'Run every location from one owner login with isolated branch data, revenue comparisons and roaming access.',
                'tags' => ['Owner console', 'Branch reports', 'Roaming passes'],
                'featured' => true,
            ],
            [
                'icon' => 'sprint',
                'title' => 'CrossFit, HIIT & Functional Boxes',
                'body' => 'Flexible plan tiers, daily attendance tracking and scoped trainer access for group-led floors.',
                'featured' => false,
            ],
            [
                'icon' => 'self_improvement',
                'title' => 'Yoga, Pilates & Dance Studios',
                'body' => 'Monthly or quarterly passes, automatic freeze extensions and timely WhatsApp class updates.',
                'featured' => false,
            ],
            [
                'icon' => 'sports_mma',
                'title' => 'Martial Arts, MMA & Boxing Clubs',
                'body' => 'Unified member profiles, Meta ad trial QR passes and automated fee due reminders.',
                'featured' => false,
            ],
            [
                'icon' => 'person_check',
                'title' => 'Personal Training Studios',
                'body' => 'Trainer assignments, member phone masking and body measurement progress on one profile.',
                'featured' => false,
            ],
        ];
        $featuredBusinessTypes = array_values(array_filter($businessTypes, fn (array $b): bool => $b['featured']));
        $specialtyBusinessTypes = array_values(array_filter($businessTypes, fn (array $b): bool => ! $b['featured']));
        $softwareBenefits = [
            [
                'icon' => 'schedule',
                'title' => 'Save Time on Daily Operations',
                'body' => 'Biometric and rotating QR check-ins, Meta lead sync and GST PDF invoices run automatically instead of in paper registers.',
                'tag' => 'Auto workflows',
            ],
            [
                'icon' => 'favorite',
                'title' => 'Improve Member Experience',
                'body' => 'Self-service Razorpay renewals, timely WhatsApp updates and body measurement progress keep members informed and engaged.',
                'tag' => 'WhatsApp & QR',
            ],
            [
                'icon' => 'currency_rupee',
                'title' => 'Increase Revenue & Reduce Leakages',
                'body' => 'Automated T-7, T-3 and T-1 WhatsApp reminders with UPI links collect renewals before memberships quietly lapse.',
                'tag' => 'UPI reminders',
            ],
            [
                'icon' => 'badge',
                'title' => 'Better Control Over Staff & Trainers',
                'body' => 'Role-based portals mask member phone numbers from desk staff, lock bulk exports to owners and log sensitive actions.',
                'tag' => 'RBAC & masking',
            ],
            [
                'icon' => 'door_front',
                'title' => 'Stop Unauthorized Floor Entry',
                'body' => 'Expired, frozen or archived passes are held at the turnstile in real time without awkward conversations at the desk.',
                'tag' => 'Turnstile sync',
            ],
            [
                'icon' => 'trending_up',
                'title' => 'Scale Your Gym with Confidence',
                'body' => 'Freeze rules, partial payment plans and multi-branch roaming keep working cleanly as your member base grows.',
                'tag' => 'Multi-branch',
            ],
        ];
        // Static festoon offsets for the CSS-only garland. Each cycle of eight
        // cards owns a smooth cubic string with rounded joins; string, clips and
        // cards translate together on the compositor with zero per-frame JS.
        $garlandOffsets = function (int $width, float $scale, int $duration): array {
            $cardWidth = $width === 2304 ? 264 : 230;
            $gap = $width === 2304 ? 24 : 20;
            $solve = function (float $x): float {
                $lo = 0.0;
                $hi = 1.0;
                for ($i = 0; $i < 24; $i++) {
                    $t = ($lo + $hi) / 2;
                    if ($t - $t ** 2 + 0.5 * $t ** 3 < $x) {
                        $lo = $t;
                    } else {
                        $hi = $t;
                    }
                }
                return ($lo + $hi) / 2;
            };
            $offsets = [];
            for ($i = 0; $i < 8; $i++) {
                $centre = $i * ($cardWidth + $gap) + $cardWidth / 2;
                $u = $centre / $width;
                $mirrored = $u > 0.5;
                $t = $solve($mirrored ? 1 - $u : $u);
                $yn = 3 * $t ** 2 - 2 * $t ** 3;
                $slope = (6 * $t * (1 - $t)) / max(0.0001, 1 - 2 * $t + 1.5 * $t ** 2);
                $rotation = rad2deg(atan($slope * (100 * $scale) / $width)) * ($mirrored ? -1 : 1);
                $offsets[] = [
                    'y' => round($scale * (8 + 100 * $yn), 1),
                    'rot' => round($rotation, 2),
                    'delay' => round(-(2 - $centre / $width) * $duration, 3),
                ];
            }
            return $offsets;
        };
        $garlandDesktop = $garlandOffsets(2304, 1.0, 23);
        $garlandMobile = $garlandOffsets(2000, 96 / 140, 23);
        $comparisonRows = [
            [
                'moment' => 'Dues',
                'manualTitle' => 'Aditya Sharma · ₹1,999 due',
                'manualNote' => 'Waiting for a call or desk visit',
                'manualStatus' => 'Due',
                'manualIcon' => 'pending',
                'fluxTitle' => 'Aditya Sharma · renewed',
                'fluxNote' => 'Validity extended automatically',
                'fluxStatus' => 'Renewed',
                'fluxIcon' => 'check_circle',
            ],
            [
                'moment' => 'Billing',
                'manualTitle' => 'Register checked twice · no payment',
                'manualNote' => 'Manual entry, no receipt sent',
                'manualStatus' => 'Unpaid',
                'manualIcon' => 'sync_problem',
                'fluxTitle' => '₹1,999 via UPI · GST invoice sent',
                'fluxNote' => 'Reconciled and delivered on WhatsApp',
                'fluxStatus' => 'Sent',
                'fluxIcon' => 'done_all',
            ],
            [
                'moment' => 'Renewals',
                'manualTitle' => "Pooja's expiry missed · no follow-up",
                'manualNote' => 'Discovered only after she stops coming',
                'manualStatus' => 'Missed',
                'manualIcon' => 'person_off',
                'fluxTitle' => 'Pooja · renewal reminder queued',
                'fluxNote' => 'Scheduled before expiry with UPI link',
                'fluxStatus' => 'Queued',
                'fluxIcon' => 'schedule_send',
            ],
            [
                'moment' => 'Door access',
                'manualTitle' => 'Floor count on paper · expired entry missed',
                'manualNote' => 'Front desk tracks check-ins by eye',
                'manualStatus' => 'Manual',
                'manualIcon' => 'visibility_off',
                'fluxTitle' => 'Live floor count · gate holds expired passes',
                'fluxNote' => 'Only active memberships unlock entry',
                'fluxStatus' => 'Enforced',
                'fluxIcon' => 'how_to_reg',
            ],
        ];
    @endphp

    {{-- 1 · Hero — hanging garland auto-sliding feature slider --}}
    <section id="home" class="relative pt-28 sm:pt-32 pb-14 sm:pb-16 overflow-hidden lime-wash dot-grid">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl relative z-10 text-center">
            <h1 class="font-headline font-extrabold text-[2.75rem] sm:text-6xl lg:text-[5.75rem] leading-[0.95] tracking-[-0.05em] text-on-surface text-balance">
                Run your gym<br class="hidden sm:block" /> <span class="text-primary">without the chasing.</span>
            </h1>
            <p class="mt-7 mx-auto max-w-[62ch] text-on-surface-variant text-base sm:text-lg leading-relaxed">
                WhatsApp renewal reminders, biometric and QR door access, UPI and GST billing, and ad leads — in one place, so your front desk stops chasing and members keep showing up.
            </p>

            <div class="mt-9 flex flex-col items-center justify-center gap-3.5">
                <a href="{{ route('request-demo') }}" class="group w-full sm:w-auto inline-flex items-center justify-center gap-2 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-headline font-bold text-sm px-8 py-4 rounded-full transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">calendar_month</span>
                    Book a live demo
                    <span class="material-symbols-outlined text-lg group-hover:translate-x-1 transition-transform" aria-hidden="true">arrow_forward</span>
                </a>
                <p class="text-sm font-medium text-on-surface-variant">
                    Includes a <strong class="font-bold text-primary">14-day free trial</strong> — no credit card required.
                </p>
            </div>

            {{-- Hanging garland: fixed repeating string, cards ride its curve as the track loops --}}
            <div class="garland relative mt-12 sm:mt-16 w-screen max-w-none left-1/2 -translate-x-1/2" role="region" aria-label="FluxFitness modules">
                <div class="garland__string" aria-hidden="true"></div>
                <div class="garland__track flex w-max">
                    @foreach (range(1, 3) as $cycle)
                        <div class="garland__cycle" @if ($cycle > 1) aria-hidden="true" @endif>
                            @foreach ($railFeatures as $index => $feature)
                                <div class="garland-card__arc" style="--arc-y:{{ $garlandDesktop[$index]['y'] }}px;--arc-y-sm:{{ $garlandMobile[$index]['y'] }}px;--arc-rot:{{ $garlandDesktop[$index]['rot'] }}deg;--arc-rot-sm:{{ $garlandMobile[$index]['rot'] }}deg;--arc-delay:{{ $garlandDesktop[$index]['delay'] }}s;--arc-delay-sm:{{ $garlandMobile[$index]['delay'] }}s;">
                                    <article class="garland-card px-5 pt-6 pb-4 text-left flex flex-col">
                                        <span class="garland-card__clip" aria-hidden="true"></span>
                                        <div class="flex-1 flex items-center justify-center rounded-2xl bg-surface-container py-4 mb-4">
                                            <span class="w-14 h-14 rounded-full bg-primary-container/35 text-primary flex items-center justify-center">
                                                <span class="material-symbols-outlined text-3xl" aria-hidden="true">{{ $feature['icon'] }}</span>
                                            </span>
                                        </div>
                                        <h3 class="font-headline font-bold text-base sm:text-lg text-on-surface">{{ $feature['title'] }}</h3>
                                        <p class="mt-0.5 text-xs text-on-surface-variant">{{ $feature['sub'] }}</p>
                                        <div class="mt-3 pt-2.5 border-t border-outline flex items-center gap-1.5 text-[11px] font-semibold text-on-surface-variant">
                                            <span class="material-symbols-outlined text-sm text-primary" aria-hidden="true">star</span>
                                            <span class="truncate">{{ $feature['tag'] }}</span>
                                        </div>
                                    </article>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- 2 · Rating & metrics CTA banner --}}
    <section id="trust-stats" aria-label="Platform highlights" class="bg-primary text-white border-y border-white/10">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl py-7 sm:py-9">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-7 lg:gap-10">
                <dl class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-white/15 flex-1">
                    @foreach ($trustMetrics as $metric)
                        <div class="py-4 sm:py-1 first:pt-0 last:pb-0 sm:first:pl-0 sm:px-7 lg:px-8 first:sm:pr-7 flex items-center sm:flex-col sm:items-start justify-between sm:justify-center gap-1.5">
                            <dt class="order-2 text-xs font-bold uppercase tracking-[0.14em] text-white/75">{{ $metric['label'] }}</dt>
                            <dd class="order-1 font-headline font-extrabold text-3xl sm:text-4xl leading-none tracking-[-0.04em] text-primary-container tabular-nums inline-flex items-center gap-1.5">
                                <span>{{ $metric['value'] }}</span>
                                @if (!empty($metric['star']))
                                    <span class="material-symbols-outlined filled text-2xl sm:text-3xl text-primary-container" aria-hidden="true">star</span>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
                <div class="flex flex-col items-stretch sm:items-end gap-2 shrink-0">
                    <a href="{{ route('request-demo') }}" class="group inline-flex items-center justify-center gap-2 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-headline font-bold text-sm px-7 py-3.5 rounded-full transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-container focus-visible:ring-offset-2 focus-visible:ring-offset-primary">
                        Book a demo
                        <span class="material-symbols-outlined text-lg group-hover:translate-x-1 transition-transform" aria-hidden="true">arrow_forward</span>
                    </a>
                    <p class="text-xs font-medium text-white/75 text-center sm:text-right">14-day free trial included</p>
                </div>
            </div>
        </div>
    </section>

    {{-- 3 · Boost revenue & efficiency — visitor-specified outcomes --}}
    <section id="boost-revenue" class="py-16 sm:py-24 bg-background">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="max-w-3xl reveal">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Boost revenue &amp; efficiency with smart gym management system</h2>
                <p class="mt-4 text-on-surface-variant text-sm sm:text-base leading-relaxed">Six everyday wins when your members, staff, billing and branches run on one platform.</p>
            </div>
            <div class="mt-10 grid sm:grid-cols-2 lg:grid-cols-3 gap-4 sm:gap-5">
                @foreach ([
                    ['icon' => 'dashboard', 'title' => 'Everything in one place', 'body' => 'Leads, members, attendance, payments and reports live on the same record instead of scattered across registers and sheets.'],
                    ['icon' => 'groups', 'title' => 'Better control over staff & trainers', 'body' => 'Give each role the workflows they need, with scoped assignments, masked phone numbers and login audit trails.'],
                    ['icon' => 'favorite', 'title' => 'Happier, more engaged members', 'body' => 'WhatsApp updates, self-service renewals and progress tracking keep members informed without a trip to the desk.'],
                    ['icon' => 'domain_add', 'title' => 'Ready to grow when you are', 'body' => 'Add branches and cross-branch roaming passes under one owner view as your gym grows into a chain.'],
                    ['icon' => 'support_agent', 'title' => 'Support that actually helps', 'body' => 'Reach our team on WhatsApp or phone, Monday to Saturday, in Hindi and English — no IVR loops.'],
                    ['icon' => 'monitoring', 'title' => 'Clear view of your revenue', 'body' => 'See collections, expenses, budget thresholds and scheduled reports together, by plan and by branch.'],
                ] as $index => $benefit)
                    <article class="paper-card benefit-card p-6 reveal" style="--reveal-delay:{{ ($index % 3) * 60 }}ms;">
                        <span class="w-11 h-11 rounded-2xl bg-primary-container/35 text-primary flex items-center justify-center"><span class="material-symbols-outlined text-2xl" aria-hidden="true">{{ $benefit['icon'] }}</span></span>
                        <h3 class="mt-5 font-headline font-bold text-lg leading-[1.15] text-on-surface text-balance">{{ $benefit['title'] }}</h3>
                        <p class="mt-2 text-sm text-on-surface-variant leading-relaxed">{{ $benefit['body'] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 4 · Feature showcase — Alternating Zig-Zag Split (single unified section) --}}
    <section id="features" class="py-16 sm:py-24 bg-white">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="text-center max-w-2xl mx-auto mb-16 sm:mb-24 reveal">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.03] tracking-[-0.04em] text-on-surface text-balance">
                    Every tool to run, automate, and scale your gym.
                </h2>
                <p class="mt-4 mx-auto max-w-[60ch] text-on-surface-variant text-sm sm:text-base leading-relaxed">
                    Lead capture, biometric access, WhatsApp renewals, GST billing, and branch reporting — 11 connected modules built to work together across your gym.
                </p>
            </div>

            <div class="space-y-20 sm:space-y-28 lg:space-y-32">
                @foreach ($featureSteps as $index => $step)
                    @php
                        $visualFirst = $index % 2 === 1;
                        $stageBg = $visualFirst ? 'bg-surface-container' : 'bg-lime-wash/80';
                    @endphp
                    <article id="feature-{{ $step['key'] }}" aria-labelledby="feature-title-{{ $step['key'] }}"
                        class="reveal scroll-mt-28 grid lg:grid-cols-12 gap-8 lg:gap-16 xl:gap-20 items-center">
                        {{-- Detail Column --}}
                        <div class="lg:col-span-6 {{ $visualFirst ? 'lg:order-2' : '' }}">
                            <div class="flex items-center gap-3">
                                <span class="font-headline font-extrabold text-xl sm:text-2xl text-primary border-b-[3px] border-primary-container pb-0.5 tabular-nums leading-none">{{ $step['num'] }}</span>
                                <span class="text-xs font-bold uppercase tracking-[0.14em] text-on-surface-variant">{{ $step['label'] }}</span>
                            </div>
                            <h3 id="feature-title-{{ $step['key'] }}" class="mt-3 font-headline font-extrabold text-2xl sm:text-4xl tracking-[-0.03em] leading-[1.08] text-on-surface text-balance">{{ $step['title'] }}</h3>
                            <p class="mt-3.5 max-w-[54ch] text-sm sm:text-base text-on-surface-variant leading-relaxed">{{ $step['summary'] }}</p>
                            <ul class="mt-6 space-y-2.5">
                                @foreach ($step['bullets'] as $bullet)
                                    <li class="flex items-start gap-2.5 text-sm text-on-surface leading-snug">
                                        <span class="material-symbols-outlined text-lg text-primary mt-0.5 flex-shrink-0" aria-hidden="true">check_circle</span>
                                        <span>{{ $bullet }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        {{-- Visual Preview Column — tinted stage + single white UI surface --}}
                        <div class="lg:col-span-6 {{ $visualFirst ? 'lg:order-1' : '' }}">
                            <div class="rounded-[24px] {{ $stageBg }} border border-outline/70 p-5 sm:p-7 lg:p-8">
                                @switch($step['key'])
                                    @case('leads')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-4">
                                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Meta &amp; Portal Lead Pipeline</span>
                                                <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant shrink-0">Sample preview</span>
                                            </div>
                                            <div class="grid grid-cols-3 gap-2.5 text-center">
                                                <div class="rounded-2xl bg-surface-container-low border border-outline-variant p-3.5 sm:p-4">
                                                    <div class="font-headline font-extrabold text-2xl sm:text-3xl text-on-surface tabular-nums">24</div>
                                                    <div class="text-[11px] font-semibold text-on-surface-variant mt-1">New Leads</div>
                                                </div>
                                                <div class="rounded-2xl bg-lime-wash p-3.5 sm:p-4">
                                                    <div class="font-headline font-extrabold text-2xl sm:text-3xl text-primary tabular-nums">11</div>
                                                    <div class="text-[11px] font-semibold text-primary mt-1">Trial Booked</div>
                                                </div>
                                                <div class="rounded-2xl bg-primary text-white p-3.5 sm:p-4">
                                                    <div class="font-headline font-extrabold text-2xl sm:text-3xl tabular-nums">8</div>
                                                    <div class="text-[11px] font-semibold text-primary-container mt-1">Converted</div>
                                                </div>
                                            </div>
                                            <div class="flex flex-wrap gap-1.5 pt-1">
                                                <span class="px-2.5 py-1 rounded-full bg-surface-container border border-outline-variant text-[11px] font-semibold text-primary">Meta Ads</span>
                                                <span class="px-2.5 py-1 rounded-full bg-surface-container border border-outline-variant text-[11px] font-semibold text-primary">Instagram</span>
                                                <span class="px-2.5 py-1 rounded-full bg-surface-container border border-outline-variant text-[11px] font-semibold text-primary">IndiaMART</span>
                                                <span class="px-2.5 py-1 rounded-full bg-surface-container border border-outline-variant text-[11px] font-semibold text-primary">JustDial</span>
                                                <span class="px-2.5 py-1 rounded-full bg-surface-container border border-outline-variant text-[11px] font-semibold text-primary">WhatsApp</span>
                                            </div>
                                        </div>
                                        @break

                                    @case('access')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-3.5">
                                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Turnstile Verification</span>
                                                <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant shrink-0">ADMS · QR</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-2 rounded-xl bg-lime-wash p-3.5 text-xs font-bold text-primary">
                                                <span class="flex items-center gap-2"><span class="material-symbols-outlined text-lg" aria-hidden="true">how_to_reg</span>Active Membership</span>
                                                <span class="px-2.5 py-1 rounded-full bg-primary text-primary-container text-[10px] tracking-wide shrink-0">UNLOCKED</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-2 rounded-xl bg-danger-container p-3.5 text-xs font-bold text-on-danger-container">
                                                <span class="flex items-center gap-2"><span class="material-symbols-outlined text-lg" aria-hidden="true">block</span>Expired / Frozen Plan</span>
                                                <span class="px-2.5 py-1 rounded-full bg-danger text-white text-[10px] tracking-wide shrink-0">DOOR HELD</span>
                                            </div>
                                            <div class="pt-1.5">
                                                <div class="flex justify-between text-xs font-medium text-on-surface-variant mb-1.5">
                                                    <span>Sample Floor Occupancy</span>
                                                    <span class="text-primary font-bold tabular-nums">68% full</span>
                                                </div>
                                                <div class="h-2.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full w-[68%] bg-primary rounded-full"></div></div>
                                            </div>
                                        </div>
                                        @break

                                    @case('whatsapp')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-4">
                                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Renewal Cadence</span>
                                                <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant shrink-0">Meta &amp; Twilio</span>
                                            </div>
                                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 text-center">
                                                <div class="rounded-xl bg-surface-container-low border border-outline-variant py-3.5 px-2">
                                                    <div class="font-headline font-extrabold text-lg text-on-surface tabular-nums">T-7</div>
                                                    <div class="text-[11px] text-on-surface-variant font-medium mt-0.5">Heads-up</div>
                                                </div>
                                                <div class="rounded-xl bg-surface-container-low border border-outline-variant py-3.5 px-2">
                                                    <div class="font-headline font-extrabold text-lg text-on-surface tabular-nums">T-3</div>
                                                    <div class="text-[11px] text-on-surface-variant font-medium mt-0.5">UPI Link</div>
                                                </div>
                                                <div class="rounded-xl bg-primary-container py-3.5 px-2">
                                                    <div class="font-headline font-extrabold text-lg text-primary tabular-nums">T-1</div>
                                                    <div class="text-[11px] text-primary font-bold mt-0.5">Final</div>
                                                </div>
                                                <div class="rounded-xl bg-primary py-3.5 px-2">
                                                    <div class="font-headline font-extrabold text-lg text-white">Paid</div>
                                                    <div class="text-[11px] text-primary-container font-semibold mt-0.5">GST PDF</div>
                                                </div>
                                            </div>
                                            <div class="rounded-xl bg-surface-container-low border border-outline-variant px-4 py-3 text-xs text-on-surface flex flex-col sm:flex-row sm:items-center justify-between gap-1.5">
                                                <span class="flex items-center gap-2 font-medium text-on-surface-variant">
                                                    <span class="material-symbols-outlined text-base text-primary shrink-0" aria-hidden="true">done_all</span>
                                                    <span>Pooja Nair · Renewal reminder · ₹1,999 UPI</span>
                                                </span>
                                                <span class="text-[11px] font-bold text-primary shrink-0">Sent · Delivered · Read</span>
                                            </div>
                                        </div>
                                        @break

                                    @case('billing')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-4">
                                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Sample GST Tax Invoice</span>
                                                <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-lime-wash text-primary shrink-0">PAID</span>
                                            </div>
                                            <div class="space-y-2.5 text-sm">
                                                <div class="flex justify-between"><span class="text-on-surface-variant">Monthly Membership</span><span class="font-semibold text-on-surface tabular-nums">₹1,694</span></div>
                                                <div class="flex justify-between"><span class="text-on-surface-variant">GST (18%)</span><span class="font-semibold text-on-surface tabular-nums">₹305</span></div>
                                                <div class="flex justify-between pt-3 border-t border-outline-variant text-base"><span class="font-bold text-on-surface">Total Collected</span><span class="font-headline font-extrabold text-primary tabular-nums">₹1,999</span></div>
                                            </div>
                                            <div class="grid grid-cols-3 gap-2 text-center text-[11px] font-semibold text-primary">
                                                <span class="py-2 rounded-xl bg-surface-container border border-outline-variant">Razorpay UPI</span>
                                                <span class="py-2 rounded-xl bg-surface-container border border-outline-variant">Partial Pay</span>
                                                <span class="py-2 rounded-xl bg-surface-container border border-outline-variant">GST PDF</span>
                                            </div>
                                        </div>
                                        @break

                                    @case('plans')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-3">
                                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Freeze &amp; Extension Engine</span>
                                                <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant shrink-0">Sample preview</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-3 p-4 rounded-2xl bg-surface-container-low border border-outline-variant">
                                                <div>
                                                    <div class="text-sm font-bold text-on-surface">Annual Pro Plan</div>
                                                    <div class="text-xs text-on-surface-variant mt-0.5">Peak access · Max 30 freeze days</div>
                                                </div>
                                                <span class="px-2.5 py-1 rounded-full bg-primary text-primary-container text-[11px] font-bold shrink-0">Active</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-3 p-4 rounded-2xl bg-lime-wash">
                                                <div>
                                                    <div class="text-sm font-bold text-primary">Freeze applied: 10 days</div>
                                                    <div class="text-xs text-primary mt-0.5">Expiry &amp; door access extended +10d</div>
                                                </div>
                                                <span class="w-10 h-10 rounded-full bg-white text-primary flex items-center justify-center shrink-0">
                                                    <span class="material-symbols-outlined text-xl" aria-hidden="true">ac_unit</span>
                                                </span>
                                            </div>
                                        </div>
                                        @break

                                    @case('members')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-4">
                                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Body Measurement Progress</span>
                                                <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant shrink-0">Sample · 6 metrics</span>
                                            </div>
                                            <div class="grid grid-cols-5 gap-3 items-end h-28 px-1" aria-hidden="true">
                                                <div class="bg-surface-container rounded-t-xl h-[86%]"></div>
                                                <div class="bg-surface-container-highest rounded-t-xl h-[74%]"></div>
                                                <div class="bg-primary-container rounded-t-xl h-[62%]"></div>
                                                <div class="bg-primary/75 rounded-t-xl h-[50%]"></div>
                                                <div class="bg-primary rounded-t-xl h-[38%]"></div>
                                            </div>
                                            <div class="grid grid-cols-5 gap-3 text-center text-[11px] font-semibold text-on-surface-variant px-1 -mt-2 tabular-nums">
                                                <span>M1</span><span>M2</span><span>M3</span><span>M4</span><span class="text-primary font-bold">M5</span>
                                            </div>
                                            <div class="flex flex-wrap gap-1.5 pt-2 border-t border-outline-variant text-[11px] font-semibold text-on-surface-variant">
                                                <span class="px-2 py-0.5 rounded-md bg-surface-container">Weight</span>
                                                <span class="px-2 py-0.5 rounded-md bg-surface-container">Body fat</span>
                                                <span class="px-2 py-0.5 rounded-md bg-surface-container">Chest</span>
                                                <span class="px-2 py-0.5 rounded-md bg-surface-container">Waist</span>
                                                <span class="px-2 py-0.5 rounded-md bg-surface-container">Hips</span>
                                                <span class="px-2 py-0.5 rounded-md bg-surface-container">Biceps</span>
                                            </div>
                                        </div>
                                        @break

                                    @case('roles')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-1">
                                            <div class="flex items-center justify-between gap-2 pb-3 mb-1 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Role Access Matrix</span>
                                                <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant shrink-0">Spatie RBAC</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-2 py-2.5 text-sm"><span class="font-bold text-on-surface">Gym Owner</span><span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-primary text-primary-container shrink-0">Full Control</span></div>
                                            <div class="flex items-center justify-between gap-2 py-2.5 border-t border-outline-variant text-sm"><span class="font-bold text-on-surface">Manager</span><span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-surface-container text-primary shrink-0">Ops &amp; Leads</span></div>
                                            <div class="flex items-center justify-between gap-2 py-2.5 border-t border-outline-variant text-sm"><span class="font-bold text-on-surface">Trainer</span><span class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-surface-container text-on-surface-variant shrink-0">Phone Masked</span></div>
                                            <div class="flex items-center justify-between gap-2 py-2.5 border-t border-outline-variant text-sm"><span class="font-bold text-on-surface">Receptionist</span><span class="text-[11px] font-semibold px-2.5 py-1 rounded-full bg-surface-container text-on-surface-variant shrink-0">No Export</span></div>
                                        </div>
                                        @break

                                    @case('expenses')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-4">
                                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Monthly Budget Tracker</span>
                                                <span class="text-[11px] font-bold text-on-warning-container bg-warning-container px-2.5 py-0.5 rounded-full tabular-nums shrink-0">Sample · 82% used</span>
                                            </div>
                                            <div class="space-y-3.5 text-xs">
                                                <div>
                                                    <div class="flex justify-between mb-1.5 font-semibold text-on-surface"><span>Salaries &amp; Rent</span><span class="font-bold tabular-nums">90%</span></div>
                                                    <div class="h-2.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full w-[90%] rounded-full bg-primary"></div></div>
                                                </div>
                                                <div>
                                                    <div class="flex justify-between mb-1.5 font-semibold text-on-surface"><span>Marketing Ads</span><span class="font-bold tabular-nums">74%</span></div>
                                                    <div class="h-2.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full w-[74%] rounded-full bg-primary-container border border-primary/20"></div></div>
                                                </div>
                                                <div>
                                                    <div class="flex justify-between mb-1.5 font-semibold text-on-surface"><span>Maintenance</span><span class="font-bold tabular-nums">42%</span></div>
                                                    <div class="h-2.5 rounded-full bg-surface-container overflow-hidden"><div class="h-full w-[42%] rounded-full bg-primary/55"></div></div>
                                                </div>
                                            </div>
                                        </div>
                                        @break

                                    @case('branches')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-2.5">
                                            <div class="flex items-center justify-between gap-2 pb-3 mb-0.5 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Branch Switcher</span>
                                                <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant shrink-0">Sample · 3 locations</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-3 p-3.5 rounded-xl bg-primary text-white text-sm font-bold">
                                                <span class="flex items-center gap-2"><span class="material-symbols-outlined text-base text-primary-container" aria-hidden="true">store</span>Main Branch</span>
                                                <span class="text-primary-container tabular-nums">₹4.2L</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-3 p-3.5 rounded-xl bg-surface-container-low border border-outline-variant text-sm font-semibold">
                                                <span class="text-on-surface">Westside Studio</span>
                                                <span class="text-primary tabular-nums font-bold">₹2.8L</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-3 p-3.5 rounded-xl bg-surface-container-low border border-outline-variant text-sm font-semibold">
                                                <span class="text-on-surface">City Center</span>
                                                <span class="text-primary tabular-nums font-bold">₹3.1L</span>
                                            </div>
                                        </div>
                                        @break

                                    @case('analytics')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-4">
                                            <div class="flex items-center justify-between gap-2 pb-3 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Gym Health Score</span>
                                                <span class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-surface-container text-on-surface-variant shrink-0">Sample · PDF · Excel</span>
                                            </div>
                                            <div class="flex items-center gap-5 sm:gap-6 py-1">
                                                <div class="w-20 h-20 sm:w-24 sm:h-24 rounded-full border-[6px] border-primary bg-lime-wash flex items-center justify-center font-headline font-extrabold text-2xl sm:text-3xl text-primary flex-shrink-0 tabular-nums">88</div>
                                                <div class="space-y-2.5 text-sm flex-1 min-w-0">
                                                    <div class="flex justify-between gap-2"><span class="text-on-surface-variant">Retention</span><span class="font-bold text-primary">Healthy</span></div>
                                                    <div class="flex justify-between gap-2 border-t border-outline-variant pt-2"><span class="text-on-surface-variant">Renewals</span><span class="font-bold text-primary">Forecasted</span></div>
                                                    <div class="flex justify-between gap-2 border-t border-outline-variant pt-2"><span class="text-on-surface-variant">Peak Load</span><span class="font-bold text-on-surface">Balanced</span></div>
                                                </div>
                                            </div>
                                        </div>
                                        @break

                                    @case('churn')
                                        <div class="rounded-2xl bg-white border border-outline p-5 sm:p-6 shadow-[0_14px_32px_-22px_rgba(22,53,31,0.28)] space-y-2.5">
                                            <div class="flex items-center justify-between gap-2 pb-3 mb-0.5 border-b border-outline-variant">
                                                <span class="text-xs font-bold text-on-surface">Churn Risk Signals</span>
                                                <span class="text-[11px] font-bold text-on-danger-container bg-danger-container px-2.5 py-0.5 rounded-full shrink-0">Action needed</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-2 p-3.5 rounded-xl bg-surface-container-low border border-outline-variant text-sm">
                                                <span class="font-semibold text-on-surface">14+ days absent</span>
                                                <span class="text-[11px] font-bold text-on-danger-container bg-danger-container px-2.5 py-0.5 rounded-full shrink-0">High risk</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-2 p-3.5 rounded-xl bg-surface-container-low border border-outline-variant text-sm">
                                                <span class="font-semibold text-on-surface">Overdue balance</span>
                                                <span class="text-[11px] font-bold text-on-warning-container bg-warning-container px-2.5 py-0.5 rounded-full shrink-0">Medium</span>
                                            </div>
                                            <div class="flex items-center justify-between gap-2 p-3.5 rounded-xl bg-lime-wash text-sm">
                                                <span class="font-bold text-primary">Weekly owner brief</span>
                                                <span class="text-[11px] font-bold text-primary shrink-0">Scheduled</span>
                                            </div>
                                        </div>
                                        @break
                                @endswitch
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 5 · Fitness business types — split header, 2 flagship plates + 4 open studio columns --}}
    <section id="business-types" class="py-16 sm:py-24 bg-background">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-6 reveal">
                <div class="max-w-2xl">
                    <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">
                        Gym Software for Every Type of Fitness Business.
                    </h2>
                    <p class="mt-4 text-on-surface-variant text-sm sm:text-base leading-relaxed max-w-[58ch]">
                        Whether you run a single neighbourhood gym or a multi-city chain, plans, access rules, WhatsApp reminders and staff portals adapt to how your floor operates.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3 shrink-0">
                    <a href="{{ route('request-demo') }}" class="inline-flex items-center gap-2 bg-primary hover:bg-primary-dim text-white font-headline font-bold text-sm px-6 py-3.5 rounded-full transition-colors">
                        See it for your setup
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                    </a>
                    <a href="#pricing" class="inline-flex items-center text-sm font-headline font-bold text-primary underline underline-offset-4 hover:text-primary-dim transition-colors px-2 py-2">
                        View plans
                    </a>
                </div>
            </div>

            {{-- Tier 1: Flagship high-volume & multi-branch formats --}}
            <div class="mt-10 sm:mt-12 grid md:grid-cols-2 gap-5 reveal" style="--reveal-delay:60ms;">
                @foreach ($featuredBusinessTypes as $biz)
                    <article class="paper-card p-6 sm:p-8 flex flex-col justify-between gap-6">
                        <div class="flex items-start gap-4 sm:gap-5">
                            <span class="w-12 h-12 rounded-2xl bg-primary-container/35 text-primary flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-2xl" aria-hidden="true">{{ $biz['icon'] }}</span>
                            </span>
                            <div class="min-w-0">
                                <h3 class="font-headline font-bold text-xl sm:text-2xl leading-[1.15] tracking-[-0.02em] text-on-surface">{{ $biz['title'] }}</h3>
                                <p class="mt-2 text-sm sm:text-[15px] text-on-surface-variant leading-relaxed max-w-[48ch]">{{ $biz['body'] }}</p>
                            </div>
                        </div>
                        <ul class="flex flex-wrap gap-2 pt-4 border-t border-outline-variant" aria-label="Key capabilities">
                            @foreach ($biz['tags'] as $tag)
                                <li class="px-3 py-1 rounded-full bg-surface-container border border-outline-variant text-xs font-semibold text-primary">{{ $tag }}</li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </div>

            {{-- Tier 2: Specialty studio formats directly on the ivory ground --}}
            <div class="mt-10 sm:mt-12 pt-9 sm:pt-10 border-t border-outline grid sm:grid-cols-2 lg:grid-cols-4 gap-x-8 gap-y-8 reveal" style="--reveal-delay:120ms;">
                @foreach ($specialtyBusinessTypes as $biz)
                    <article class="flex flex-col">
                        <span class="w-10 h-10 rounded-xl bg-lime-wash text-primary flex items-center justify-center flex-shrink-0">
                            <span class="material-symbols-outlined text-xl" aria-hidden="true">{{ $biz['icon'] }}</span>
                        </span>
                        <h3 class="mt-4 font-headline font-bold text-lg leading-[1.2] tracking-[-0.01em] text-on-surface text-balance">{{ $biz['title'] }}</h3>
                        <p class="mt-2 text-sm text-on-surface-variant leading-relaxed">{{ $biz['body'] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 6 · Benefits of using gym management software — clean ruled ledger --}}
    <section id="software-benefits" class="py-16 sm:py-24 bg-white">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="flex flex-col lg:flex-row lg:items-end lg:justify-between gap-6 reveal">
                <div class="max-w-2xl">
                    <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">
                        Benefits of Using Gym Management Software.
                    </h2>
                    <p class="mt-4 text-on-surface-variant text-sm sm:text-base leading-relaxed max-w-[58ch]">
                        Move past paper registers, missed renewals and scattered spreadsheets — here is what changes from day one.
                    </p>
                </div>
                <div class="shrink-0">
                    <p class="inline-flex items-center gap-2 text-sm font-semibold text-primary">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">verified</span>
                        14-day free trial · No credit card required
                    </p>
                </div>
            </div>

            <ul class="mt-10 sm:mt-12 border-y border-outline divide-y divide-outline reveal" style="--reveal-delay:80ms;">
                @foreach ($softwareBenefits as $item)
                    <li class="py-6 sm:py-7 px-2 sm:px-4 grid md:grid-cols-12 gap-3 md:gap-6 items-start md:items-center transition-colors hover:bg-lime-wash/40">
                        <div class="md:col-span-5 lg:col-span-4 flex items-start sm:items-center gap-3.5 sm:gap-4">
                            <span class="w-10 h-10 rounded-full bg-lime-wash text-primary flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-xl" aria-hidden="true">{{ $item['icon'] }}</span>
                            </span>
                            <h3 class="font-headline font-bold text-lg sm:text-xl leading-[1.2] text-on-surface text-balance">{{ $item['title'] }}</h3>
                        </div>
                        <p class="md:col-span-5 lg:col-span-6 text-sm sm:text-base text-on-surface-variant leading-relaxed pl-[54px] sm:pl-14 md:pl-0 max-w-[60ch]">{{ $item['body'] }}</p>
                        <div class="pl-[54px] sm:pl-14 md:pl-0 md:col-span-2 flex md:justify-end">
                            <span class="inline-flex items-center px-3 py-1 rounded-full bg-surface-container border border-outline-variant text-xs font-semibold text-primary whitespace-nowrap">{{ $item['tag'] }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- 7 · Why choose us — numbered reasons in one ruled editorial plate --}}
    <section id="why-choose-us" class="py-16 sm:py-24 bg-background">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="max-w-3xl reveal">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Why choose FluxFitness.</h2>
                <p class="mt-4 text-on-surface-variant text-sm sm:text-base leading-relaxed">Built for the way Indian gyms actually run — less chasing at the desk, more control for the owner.</p>
            </div>
            <div class="mt-10 paper-card px-6 sm:px-10 py-1 sm:py-2 reveal" style="--reveal-delay:80ms;">
                <div class="grid sm:grid-cols-2 sm:gap-x-12">
                    @foreach ([
                        ['n' => '01', 'title' => 'One system, one member record', 'body' => 'Leads, check-ins, payments and health measurements stay tied to the same profile — no re-entering the same contact in three tools.'],
                        ['n' => '02', 'title' => 'Automated, not chased by hand', 'body' => 'T-7, T-3 and T-1 WhatsApp reminders with UPI links and GST receipts handle renewals before the front desk has to call.'],
                        ['n' => '03', 'title' => 'Built for Indian gym workflows', 'body' => 'Razorpay and UPI collections, GST invoicing, biometric consent and Meta, IndiaMART and JustDial leads work together out of the box.'],
                        ['n' => '04', 'title' => 'Control that scales with branches', 'body' => 'Role-scoped portals, phone number masking and audit trails give owners oversight across every location without sharing every password.'],
                    ] as $index => $reason)
                        <article class="py-6 sm:py-8 border-t border-outline first:border-t-0 sm:border-t-0 @if ($index >= 2) sm:border-t sm:border-outline @endif @if ($index % 2 === 1) sm:pl-10 sm:border-l sm:border-outline @endif">
                            <div class="flex items-start gap-4 sm:gap-5">
                                <span class="font-headline font-extrabold text-2xl sm:text-3xl leading-none text-primary border-b-[3px] border-primary-container pb-1 flex-shrink-0 tabular-nums">{{ $reason['n'] }}</span>
                                <div>
                                    <h3 class="font-headline font-bold text-lg sm:text-xl leading-[1.15] text-on-surface">{{ $reason['title'] }}</h3>
                                    <p class="mt-2.5 text-sm text-on-surface-variant leading-relaxed">{{ $reason['body'] }}</p>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- 8 · Solutions — manual vs Flux comparison, journey, calculator --}}
    <section id="solutions" class="py-16 sm:py-24 bg-white">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl space-y-14 sm:space-y-20">
            <div class="max-w-3xl reveal">
                <h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">The same day. Two very different gyms.</h2>
                <p class="mt-4 text-on-surface-variant text-sm sm:text-base leading-relaxed">Compare four moments from the same day side by side — the register book run by hand on the left, IronCore Fitness running on FluxFitness on the right.</p>
            </div>

            <div class="paper-card overflow-hidden reveal" x-data="{ view: 'both' }">
                {{-- Top bar: context + view switcher --}}
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 px-4 sm:px-6 py-4 bg-white border-b border-outline">
                    <span class="text-xs font-bold uppercase tracking-[0.14em] text-on-surface-variant">Sample day · 4 moments compared</span>
                    <div class="inline-flex items-center p-1 rounded-full bg-surface-container border border-outline self-start sm:self-auto" role="group" aria-label="Comparison view">
                        <button type="button" @click="view = 'both'" :aria-pressed="String(view === 'both')"
                            :class="view === 'both' ? 'bg-primary text-white shadow-sm' : 'text-on-surface-variant hover:text-on-surface'"
                            class="px-3.5 py-1.5 rounded-full text-xs font-bold transition-colors cursor-pointer whitespace-nowrap">Side by side</button>
                        <button type="button" @click="view = 'manual'" :aria-pressed="String(view === 'manual')"
                            :class="view === 'manual' ? 'bg-manual-ink text-white shadow-sm' : 'text-on-surface-variant hover:text-on-surface'"
                            class="px-3.5 py-1.5 rounded-full text-xs font-bold transition-colors cursor-pointer whitespace-nowrap">By hand</button>
                        <button type="button" @click="view = 'flux'" :aria-pressed="String(view === 'flux')"
                            :class="view === 'flux' ? 'bg-primary text-white shadow-sm' : 'text-on-surface-variant hover:text-on-surface'"
                            class="px-3.5 py-1.5 rounded-full text-xs font-bold transition-colors cursor-pointer whitespace-nowrap">With FluxFitness</button>
                    </div>
                </div>

                {{-- Single responsive comparison board — no duplicate mobile/desktop DOM, zero layout thrashing --}}
                <div class="grid grid-cols-1" :class="view === 'both' ? 'md:grid-cols-2' : 'grid-cols-1'">
                    {{-- Column headers --}}
                    <div x-show="view !== 'flux'" class="px-5 sm:px-7 py-4 bg-manual-surface border-b border-manual-border flex items-center justify-between gap-3"
                        :class="view === 'both' ? 'md:border-r md:border-r-outline' : ''">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <span class="w-8 h-8 rounded-lg bg-white/80 border border-manual-border text-manual-ink flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">edit_note</span>
                            </span>
                            <span class="font-headline font-bold text-sm sm:text-base text-manual-ink truncate">Register book · by hand</span>
                        </span>
                        <span class="px-2.5 py-1 rounded-full bg-white/75 border border-manual-border text-xs font-bold text-manual-ink flex-shrink-0">Manual</span>
                    </div>

                    <div x-show="view !== 'manual'" class="px-5 sm:px-7 py-4 bg-lime-wash/75 border-b border-outline flex items-center justify-between gap-3">
                        <span class="flex items-center gap-2.5 min-w-0">
                            <span class="w-8 h-8 rounded-lg bg-primary text-primary-container flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">task_alt</span>
                            </span>
                            <span class="font-headline font-bold text-sm sm:text-base text-on-surface truncate">IronCore Fitness · Today</span>
                        </span>
                        <span class="px-2.5 py-1 rounded-full bg-primary text-primary-container text-xs font-bold flex-shrink-0">FluxFitness</span>
                    </div>
                </div>

                {{-- Aligned moment rows: each pair shares one CSS grid row so heights always match --}}
                <div class="divide-y divide-outline">
                    @foreach ($comparisonRows as $row)
                        <div class="grid grid-cols-1 group/row" :class="view === 'both' ? 'md:grid-cols-2' : 'grid-cols-1'">
                            {{-- Manual cell --}}
                            <div x-show="view !== 'flux'" class="px-5 sm:px-7 py-5 bg-manual-surface/70 group-hover/row:bg-manual-surface transition-colors flex flex-col gap-3"
                                :class="view === 'both' ? 'md:border-r md:border-r-outline border-b md:border-b-0 border-manual-border/70' : ''">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold uppercase tracking-[0.12em] text-manual-ink/80">{{ $row['moment'] }}</span>
                                    <span class="px-2.5 py-0.5 rounded-full bg-white/80 border border-manual-border text-xs font-semibold text-manual-ink">{{ $row['manualStatus'] }}</span>
                                </div>
                                <div class="flex items-start gap-3.5">
                                    <span class="w-10 h-10 rounded-xl bg-error-container/80 text-error flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <span class="material-symbols-outlined text-xl" aria-hidden="true">{{ $row['manualIcon'] }}</span>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-manual-ink leading-snug">{{ $row['manualTitle'] }}</p>
                                        <p class="mt-0.5 text-xs text-manual-ink/80 leading-relaxed">{{ $row['manualNote'] }}</p>
                                    </div>
                                </div>
                            </div>

                            {{-- FluxFitness cell --}}
                            <div x-show="view !== 'manual'" class="px-5 sm:px-7 py-5 bg-white group-hover/row:bg-lime-wash/35 transition-colors flex flex-col gap-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-bold uppercase tracking-[0.12em] text-on-surface-variant">{{ $row['moment'] }}</span>
                                    <span class="px-2.5 py-0.5 rounded-full bg-lime-wash border border-primary/15 text-xs font-bold text-primary">{{ $row['fluxStatus'] }}</span>
                                </div>
                                <div class="flex items-start gap-3.5">
                                    <span class="w-10 h-10 rounded-xl bg-primary-container/45 text-primary flex items-center justify-center flex-shrink-0 mt-0.5">
                                        <span class="material-symbols-outlined text-xl" aria-hidden="true">{{ $row['fluxIcon'] }}</span>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-bold text-on-surface leading-snug">{{ $row['fluxTitle'] }}</p>
                                        <p class="mt-0.5 text-xs text-on-surface-variant leading-relaxed">{{ $row['fluxNote'] }}</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Matched summary footers --}}
                <div class="grid grid-cols-1 border-t border-outline" :class="view === 'both' ? 'md:grid-cols-2' : 'grid-cols-1'">
                    <p x-show="view !== 'flux'" class="px-5 sm:px-7 py-4 bg-manual-surface text-xs sm:text-sm font-bold text-manual-ink flex items-center gap-2.5"
                        :class="view === 'both' ? 'md:border-r md:border-r-outline border-b md:border-b-0 border-manual-border/70' : ''">
                        <span class="material-symbols-outlined text-lg flex-shrink-0" aria-hidden="true">history</span>
                        <span>Chased by hand, whenever someone remembers</span>
                    </p>
                    <p x-show="view !== 'manual'" class="px-5 sm:px-7 py-4 bg-lime-wash/55 text-xs sm:text-sm font-bold text-primary flex items-center gap-2.5">
                        <span class="material-symbols-outlined text-lg flex-shrink-0" aria-hidden="true">verified</span>
                        <span>Tracked, reminded and collected on its own</span>
                    </p>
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
                <div class="lg:hidden sticky top-[80px] z-20 -mx-4 px-4 py-2 bg-white border-b border-outline">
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
                            <div class="md:col-span-7 relative min-h-[280px] sm:min-h-[330px] lg:min-h-[400px] overflow-hidden bg-lime-wash flex items-center justify-center p-5 sm:p-8">
                                <div class="journey-parallax absolute -top-10 -right-8 w-44 h-44 sm:w-56 sm:h-56 rounded-full bg-white/55" style="--parallax-depth: -38px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute -bottom-12 -left-10 w-40 h-40 sm:w-48 sm:h-48 rounded-[2rem] bg-primary-container/60" style="--parallax-depth: 26px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute top-8 left-6 w-14 h-14 rounded-2xl bg-primary/10" style="--parallax-depth: -20px;" aria-hidden="true"></div>
                                <div class="journey-parallax relative w-full max-w-[330px] sm:max-w-[368px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]" style="--parallax-depth: 18px;">
                                    <div class="flex items-center justify-between pb-2.5 border-b border-outline">
                                        <span class="flex items-center gap-1.5 text-[11px] font-bold text-on-surface"><span class="material-symbols-outlined text-base text-primary" aria-hidden="true">chat</span> FluxFitness · WhatsApp</span>
                                        <span class="text-[10px] font-bold text-primary">Trial pass</span>
                                    </div>
                                    <div class="mt-3 space-y-2.5">
                                        <p class="bg-surface-container rounded-xl rounded-tl-md p-3 text-xs text-on-surface leading-relaxed">"Hi Aditya! Your free 1-day trial pass for IronCore Fitness is ready."</p>
                                        <div class="bg-surface-container rounded-lg p-2.5 flex justify-between gap-2 text-[11px]"><span>1-day trial QR</span><span class="font-bold text-primary">Valid until tomorrow</span></div>
                                        <p class="text-[10px] text-on-surface-variant">Sent as soon as the Meta ad lead lands</p>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">01</span>
                                <h4 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">A lead clicks an ad. A pass goes out.</h4>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">FluxFitness creates the CRM profile and sends a WhatsApp greeting with a one-day trial QR code.</p>
                                <ul class="mt-5 space-y-2 text-xs sm:text-[13px] text-on-surface">
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>CRM profile created on lead capture</li>
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>Dynamic trial QR on WhatsApp</li>
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>Meta &amp; WhatsApp in sync</li>
                                </ul>
                            </div>
                        </div>
                    </article>

                    {{-- Step 2 · Biometric gate --}}
                    <article id="journey-step-2" data-journey-card="2" :class="step === 2 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[280px] sm:min-h-[330px] lg:min-h-[400px] overflow-hidden bg-surface-container flex items-center justify-center p-5 sm:p-8">
                                <div class="journey-parallax absolute -top-12 -left-10 w-48 h-48 sm:w-60 sm:h-60 rounded-full bg-white/70" style="--parallax-depth: -38px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute -bottom-14 -right-8 w-44 h-44 sm:w-52 sm:h-52 rounded-[2rem] bg-primary-container/55" style="--parallax-depth: 26px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute top-6 right-8 w-12 h-12 rounded-2xl bg-primary/10" style="--parallax-depth: -20px;" aria-hidden="true"></div>
                                <div class="journey-parallax relative w-full max-w-[330px] sm:max-w-[368px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]" style="--parallax-depth: 18px;">
                                    <div class="flex items-center justify-between pb-2.5 border-b border-outline">
                                        <span class="flex items-center gap-1.5 text-[11px] font-bold text-on-surface"><span class="material-symbols-outlined text-base text-primary" aria-hidden="true">fingerprint</span> Turnstile #1 · live gate</span>
                                        <span class="text-[10px] font-bold text-primary">Gate #1</span>
                                    </div>
                                    <div class="mt-3 space-y-2">
                                        <div class="bg-error-container rounded-lg p-2.5 flex items-center justify-between gap-2 text-[11px]"><span class="font-bold text-error flex items-center gap-1.5"><span class="material-symbols-outlined text-base" aria-hidden="true">block</span> Gate held · expired pass</span><span class="font-mono text-[10px] text-error/80 flex-shrink-0">06:45 AM</span></div>
                                        <div class="bg-surface-container rounded-lg p-2.5 flex items-center justify-between gap-2 text-[11px]"><span class="font-bold text-primary flex items-center gap-1.5"><span class="material-symbols-outlined text-base" aria-hidden="true">how_to_reg</span> Aditya · trial QR accepted</span><span class="font-mono text-[10px] text-on-surface-variant flex-shrink-0">06:42 AM</span></div>
                                        <p class="text-[10px] text-on-surface-variant">Active passes open the gate; expired ones stop there</p>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">02</span>
                                <h4 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">The turnstile knows who's active.</h4>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">Aditya's trial QR opens the gate. Expired members are held at the door and get a renewal prompt on their phone.</p>
                                <ul class="mt-5 space-y-2 text-xs sm:text-[13px] text-on-surface">
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>Fingerprint, face and QR check-ins</li>
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>Expired passes held at the turnstile</li>
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>Every entry logged automatically</li>
                                </ul>
                            </div>
                        </div>
                    </article>

                    {{-- Step 3 · Due reminders --}}
                    <article id="journey-step-3" data-journey-card="3" :class="step === 3 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[280px] sm:min-h-[330px] lg:min-h-[400px] overflow-hidden bg-lime-wash flex items-center justify-center p-5 sm:p-8">
                                <div class="journey-parallax absolute -top-12 -right-10 w-48 h-48 sm:w-60 sm:h-60 rounded-full bg-white/55" style="--parallax-depth: -38px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute -bottom-12 -left-8 w-44 h-44 sm:w-52 sm:h-52 rounded-[2rem] bg-primary-container/60" style="--parallax-depth: 26px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute bottom-8 right-10 w-12 h-12 rounded-2xl bg-primary/10" style="--parallax-depth: -20px;" aria-hidden="true"></div>
                                <div class="journey-parallax relative w-full max-w-[330px] sm:max-w-[368px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]" style="--parallax-depth: 18px;">
                                    <div class="flex items-center justify-between pb-2.5 border-b border-outline">
                                        <span class="flex items-center gap-1.5 text-[11px] font-bold text-on-surface"><span class="material-symbols-outlined text-base text-primary" aria-hidden="true">schedule</span> FluxFitness · WhatsApp</span>
                                        <span class="text-[10px] font-bold text-primary">3 days to expiry</span>
                                    </div>
                                    <div class="mt-3 space-y-2.5">
                                        <p class="bg-surface-container rounded-xl rounded-tl-md p-3 text-xs text-on-surface leading-relaxed">"Hi Aditya! Your membership expires in 3 days. Renew with UPI to keep your access."</p>
                                        <div class="bg-surface-container rounded-lg p-2.5 flex justify-between gap-2 text-[11px]"><span>Pay ₹1,999 via UPI</span><span class="font-bold text-primary flex-shrink-0">UPI link</span></div>
                                        <p class="text-[10px] text-on-surface-variant">Reminder sent before expiry</p>
                                    </div>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">03</span>
                                <h4 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">No awkward payment calls.</h4>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">Expiry dates are tracked automatically and a polite WhatsApp notice goes out three days before, with a UPI payment link.</p>
                                <ul class="mt-5 space-y-2 text-xs sm:text-[13px] text-on-surface">
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>3-day pre-expiry alert</li>
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>WhatsApp reminder on schedule</li>
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>UPI link in the message</li>
                                </ul>
                            </div>
                        </div>
                    </article>

                    {{-- Step 4 · UPI & GST invoice --}}
                    <article id="journey-step-4" data-journey-card="4" :class="step === 4 ? 'is-active' : ''" class="scroll-card paper-card overflow-hidden scroll-mt-36">
                        <div class="grid md:grid-cols-12">
                            <div class="md:col-span-7 relative min-h-[280px] sm:min-h-[330px] lg:min-h-[400px] overflow-hidden bg-surface-container flex items-center justify-center p-5 sm:p-8">
                                <div class="journey-parallax absolute -top-10 -left-8 w-44 h-44 sm:w-56 sm:h-56 rounded-full bg-white/70" style="--parallax-depth: -38px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute -bottom-14 -right-10 w-44 h-44 sm:w-52 sm:h-52 rounded-[2rem] bg-primary-container/55" style="--parallax-depth: 26px;" aria-hidden="true"></div>
                                <div class="journey-parallax absolute top-7 left-8 w-12 h-12 rounded-2xl bg-primary/10" style="--parallax-depth: -20px;" aria-hidden="true"></div>
                                <div class="journey-parallax relative w-full max-w-[330px] sm:max-w-[368px] bg-white border border-outline rounded-2xl p-4 sm:p-5 shadow-[0_18px_40px_-24px_rgba(22,53,31,0.4)]" style="--parallax-depth: 18px;">
                                    <div class="flex items-center justify-between pb-2.5 border-b border-outline">
                                        <span class="flex items-center gap-1.5 text-[11px] font-bold text-on-surface"><span class="material-symbols-outlined text-base text-primary" aria-hidden="true">receipt_long</span> GST invoice · sample</span>
                                        <span class="text-[11px] font-bold text-primary flex-shrink-0">₹1,999.00</span>
                                    </div>
                                    <div class="mt-3 space-y-2.5">
                                        <div class="bg-surface-container rounded-lg p-2.5 flex justify-between gap-2 text-[11px]"><span class="text-on-surface-variant">Aditya Sharma · Annual</span><span class="font-bold text-on-surface flex-shrink-0">Paid via UPI</span></div>
                                        <div class="bg-surface-container rounded-lg p-2.5 flex justify-between gap-2 text-[11px]"><span class="text-on-surface-variant">Invoice PDF on WhatsApp</span><span class="font-bold text-primary flex-shrink-0">Sent</span></div>
                                        <p class="text-[10px] text-on-surface-variant">Validity extends as soon as payment lands</p>
                                    </div>
                                    <span class="absolute -top-3 -right-3 sm:-top-4 sm:-right-4 w-10 h-10 sm:w-11 sm:h-11 rounded-full bg-primary-container border-2 border-white flex items-center justify-center shadow-[0_8px_18px_-8px_rgba(22,53,31,0.45)]" aria-hidden="true"><span class="material-symbols-outlined text-primary text-xl">check</span></span>
                                </div>
                            </div>
                            <div class="md:col-span-5 p-6 sm:p-8 lg:p-9 flex flex-col justify-center">
                                <span class="inline-flex w-9 h-9 items-center justify-center rounded-full bg-primary-container text-on-primary-container font-mono text-[11px] font-bold">04</span>
                                <h4 class="mt-5 font-headline font-extrabold text-2xl sm:text-[1.75rem] leading-[1.08] tracking-[-0.03em] text-on-surface">Paid, extended, invoiced.</h4>
                                <p class="mt-3 text-sm text-on-surface-variant leading-relaxed">As soon as Aditya's payment lands, his validity is extended and a GST invoice PDF is sent on WhatsApp.</p>
                                <ul class="mt-5 space-y-2 text-xs sm:text-[13px] text-on-surface">
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>Membership validity extended</li>
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>GST invoice PDF generated</li>
                                    <li class="flex items-center gap-2.5"><span class="w-1.5 h-1.5 rounded-full bg-primary-container flex-shrink-0" aria-hidden="true"></span>Delivered on WhatsApp</li>
                                </ul>
                            </div>
                        </div>
                    </article>
                </div>
            </div>

            {{-- Revenue calculator --}}
            <div class="paper-card p-6 sm:p-10 reveal"
                x-data="{
                    gymMembers: 350,
                    selectedPreset: 350,
                    renewals: 5,
                    fee: 1999,
                    setPreset(v) { this.selectedPreset = v; this.gymMembers = v },
                    get safeFee() { return Math.max(0, Number(this.fee) || 0) },
                    get monthlyRecovery() { return '₹' + (this.renewals * this.safeFee).toLocaleString('en-IN') },
                    get annualRecovery() { return '₹' + (this.renewals * this.safeFee * 12).toLocaleString('en-IN') },
                    get annualRenewals() { return (this.renewals * 12).toLocaleString('en-IN') },
                    get baseShare() { return ((this.renewals / Math.max(this.gymMembers, 1)) * 100).toFixed(1) + '%' }
                }">
                <div class="grid lg:grid-cols-12 gap-8 lg:gap-12 items-center">
                    <div class="lg:col-span-6 space-y-6">
                        <h3 class="font-headline font-bold text-2xl sm:text-3xl text-on-surface">What one more renewal is worth.</h3>
                        <p class="text-on-surface-variant text-sm leading-relaxed">Set your own numbers. This is plain arithmetic — renewals saved each month × your average monthly fee — not a forecast.</p>
                        <div class="space-y-2"><div class="text-xs font-bold uppercase tracking-widest text-on-surface-variant">Quick presets</div><div class="grid grid-cols-4 gap-2">
                            <button type="button" @click="setPreset(150)" :aria-pressed="String(selectedPreset === 150)" :class="selectedPreset === 150 ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="p-2 rounded-2xl border text-xs cursor-pointer text-center transition-colors">150 <span class="text-xs block opacity-75">Studio</span></button>
                            <button type="button" @click="setPreset(350)" :aria-pressed="String(selectedPreset === 350)" :class="selectedPreset === 350 ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="p-2 rounded-2xl border text-xs cursor-pointer text-center transition-colors">350 <span class="text-xs block opacity-75">Medium</span></button>
                            <button type="button" @click="setPreset(750)" :aria-pressed="String(selectedPreset === 750)" :class="selectedPreset === 750 ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="p-2 rounded-2xl border text-xs cursor-pointer text-center transition-colors">750 <span class="text-xs block opacity-75">Large</span></button>
                            <button type="button" @click="setPreset(1200)" :aria-pressed="String(selectedPreset === 1200)" :class="selectedPreset === 1200 ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="p-2 rounded-2xl border text-xs cursor-pointer text-center transition-colors">1200+ <span class="text-xs block opacity-75">Chain</span></button>
                        </div></div>
                        <div class="space-y-3 pt-2">
                            <div class="flex justify-between items-center text-sm font-bold"><span class="text-on-surface-variant">Active members</span><span class="text-2xl font-headline font-bold text-primary tabular-nums" x-text="gymMembers + ' members'"></span></div>
                            <input type="range" min="50" max="1500" step="25" x-model.number="gymMembers" @input="selectedPreset = null" class="w-full h-2 rounded-full bg-outline accent-primary cursor-pointer" aria-label="Active member count" />
                            <div class="flex justify-between text-xs text-on-surface-variant font-mono tabular-nums"><span>50</span><span>500</span><span>1500+</span></div>
                        </div>
                        <div class="space-y-3 pt-2 border-t border-outline">
                            <div class="flex justify-between items-center text-sm font-bold"><label for="renewals-saved" class="text-on-surface-variant">Renewals saved each month</label><span class="text-2xl font-headline font-bold text-primary tabular-nums" x-text="renewals"></span></div>
                            <input id="renewals-saved" type="range" min="1" max="25" step="1" x-model.number="renewals" class="w-full h-2 rounded-full bg-outline accent-primary cursor-pointer" />
                            <div class="space-y-1.5"><label for="average-fee" class="block text-xs font-bold uppercase tracking-wider text-on-surface-variant">Your average monthly fee (₹)</label><input id="average-fee" type="number" min="0" max="50000" step="100" x-model.number="fee" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container-low border border-outline focus:border-primary focus:ring-2 focus:ring-primary/15 text-sm text-on-surface outline-none tabular-nums" /></div>
                        </div>
                    </div>
                    <div class="lg:col-span-6 grid grid-cols-2 gap-3">
                        <div class="col-span-2 border border-outline rounded-2xl bg-primary-container/25 p-6 space-y-2"><div class="text-xs font-bold uppercase tracking-widest text-on-surface">Recovered dues per month</div><div class="font-headline font-bold text-3xl sm:text-5xl text-primary tabular-nums" x-text="monthlyRecovery"></div><div class="flex justify-between text-xs text-on-surface-variant pt-2 border-t border-outline/70"><span>Over twelve months</span><span class="font-bold text-on-surface tabular-nums" x-text="annualRecovery"></span></div></div>
                        <div class="border border-outline rounded-2xl p-4 space-y-1 bg-white"><div class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">Renewals in a year</div><div class="text-2xl font-headline font-bold text-on-surface tabular-nums" x-text="annualRenewals"></div><p class="text-xs text-on-surface-variant">At your chosen monthly pace.</p></div>
                        <div class="border border-outline rounded-2xl p-4 space-y-1 bg-white"><div class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">Share of member base</div><div class="text-2xl font-headline font-bold text-on-surface tabular-nums" x-text="baseShare"></div><p class="text-xs text-on-surface-variant">Renewals vs active members.</p></div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 9 · Pricing --}}
    <section id="pricing" class="py-16 sm:py-24 bg-background">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl">
            <div class="max-w-3xl reveal"><h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Simple, predictable rates.</h2><p class="mt-4 text-on-surface-variant text-sm sm:text-base">No hidden setup fees. No long-term lock-in. Cancel anytime.</p></div>
            @error('selectedPlan')
                <div role="alert" class="mt-6 max-w-6xl mx-auto rounded-2xl border border-error-container bg-error-container px-5 py-3.5 text-sm font-semibold text-error">{{ $message }}</div>
            @enderror
            <div class="mt-10 grid md:grid-cols-2 lg:grid-cols-3 gap-5 max-w-6xl mx-auto items-stretch">
                @foreach ($this->plans as $index => $plan)
                    @php $isFeatured = !empty($plan->badge) || $index === 1; @endphp
                    <div class="relative flex flex-col justify-between p-7 sm:p-8 {{ $isFeatured ? 'ink-plate text-white lg:-translate-y-2' : 'paper-card' }}">
                        @if (!empty($plan->badge))
                            <span class="absolute -top-3.5 left-6 bg-primary-container text-on-primary-container px-3 py-1 rounded-full text-xs font-bold uppercase tracking-widest">{{ $plan->badge }}</span>
                        @endif
                        <div class="space-y-5">
                            <div><h3 class="font-headline font-bold text-2xl {{ $isFeatured ? 'text-white' : 'text-on-surface' }}">{{ $plan->name }}</h3><p class="mt-1 text-xs sm:text-sm leading-relaxed min-h-[40px] {{ $isFeatured ? 'text-white/70' : 'text-on-surface-variant' }}">{{ $plan->brief_description }}</p></div>
                            <div class="pb-5 border-b {{ $isFeatured ? 'border-white/20' : 'border-outline' }}">
                                @if ($plan->isFree())
                                    <div class="flex items-baseline gap-1"><span class="font-headline font-bold text-4xl sm:text-5xl tabular-nums {{ $isFeatured ? 'text-white' : 'text-on-surface' }}">Free</span><span class="text-xs {{ $isFeatured ? 'text-white/60' : 'text-on-surface-variant' }}">/Forever</span></div>
                                @else
                                    <div class="flex items-baseline gap-1"><span class="font-headline font-bold text-4xl sm:text-5xl tabular-nums {{ $isFeatured ? 'text-white' : 'text-on-surface' }}">{{ $plan->currency->getSymbol() }}{{ number_format($plan->price_yearly) }}</span><span class="text-xs {{ $isFeatured ? 'text-white/60' : 'text-on-surface-variant' }}">/Year</span></div>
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
                            <button type="button" wire:click="selectPlan({{ $plan->id }})" wire:loading.attr="disabled" wire:target="selectPlan({{ $plan->id }})" class="cursor-pointer w-full py-4 rounded-full font-headline font-bold text-sm sm:text-base uppercase tracking-wider transition-colors disabled:opacity-70 disabled:cursor-not-allowed {{ $isFeatured ? 'bg-primary-container text-on-primary-container hover:bg-primary-fixed-dim focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-container focus-visible:ring-offset-2 focus-visible:ring-offset-primary' : 'bg-primary text-white hover:bg-primary-dim' }}">
                                <span wire:loading.remove wire:target="selectPlan({{ $plan->id }})">{{ $plan->isFree() ? 'Get started free' : 'Choose ' . $plan->name }}</span>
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

    {{-- 10 · FAQ --}}
    <section id="faq" class="py-16 sm:py-24 bg-white"
        x-data="{
            activeAccordion: 1,
            searchQuery: '',
            activeCategory: 'all',
            allOpen: false,
            faqs: [
                { id: 1, category: 'trial', question: 'How does the 14-day free trial work?', answer: 'You get full access to every feature for 14 days, with no credit card or upfront payment required.' },
                { id: 2, category: 'whatsapp', question: 'How do WhatsApp reminders and UPI collection work?', answer: 'FluxFitness tracks expiry dates and sends WhatsApp reminders on the T-7, T-3 and T-1 schedule with a UPI payment link. When members pay, validity renews and a GST receipt is generated.' },
                { id: 3, category: 'hardware', question: 'Does it connect with biometric & face turnstile gates?', answer: 'Yes. FluxFitness integrates with biometric brands including eSSL, Realtime, ZKTeco and Hikvision, as well as turnstile gates. Expired members are denied entry and prompted to renew. Biometric consent is collected before template capture.' },
                { id: 4, category: 'migration', question: 'Can we import members from Excel or other software?', answer: 'Use the built-in Excel/CSV importer, or share your spreadsheet with our onboarding team on WhatsApp to map member details, payment history and active membership dates.' },
                { id: 5, category: 'multigym', question: 'Can I manage multiple branches under one account?', answer: 'Yes. Owners compare branch revenue, attendance and staff performance from one desk, and can configure cross-branch roaming passes so members can train at any location.' },
                { id: 6, category: 'migration', question: 'Is my member directory safe from staff stealing numbers?', answer: 'Yes. FluxFitness provides phone number masking and disables bulk Excel export rights for trainers and desk staff. Only the gym owner or super admin holds export and financial visibility rights.' },
            ],
            toggleAll() { this.allOpen = !this.allOpen; this.activeAccordion = this.allOpen ? 'all' : null },
            isOpen(id) { return this.activeAccordion === 'all' || this.activeAccordion === id },
            toggle(id) {
                if (this.activeAccordion === 'all') { this.activeAccordion = id }
                else { this.activeAccordion = this.activeAccordion === id ? null : id }
                this.allOpen = this.activeAccordion === 'all'
            },
            matches(item) {
                const categoryMatches = this.activeCategory === 'all' || this.activeCategory === item.category;
                const q = this.searchQuery.trim().toLowerCase();
                return categoryMatches && (q === '' || item.question.toLowerCase().includes(q) || item.answer.toLowerCase().includes(q));
            }
        }">
        <div class="container mx-auto px-4 sm:px-6 max-w-5xl space-y-9">
            <div class="max-w-3xl reveal"><h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Questions, answered.</h2><p class="mt-4 text-on-surface-variant text-sm sm:text-base">Setup, hardware, migration and multi-branch details.</p></div>
            <div class="paper-card p-4 sm:p-6 space-y-4 max-w-4xl mx-auto">
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                    <div class="relative flex-1"><span class="material-symbols-outlined absolute left-4 top-1/2 -translate-y-1/2 text-on-surface-variant text-xl pointer-events-none" aria-hidden="true">search</span><input type="search" x-model="searchQuery" aria-label="Search frequently asked questions" placeholder="Search questions — WhatsApp, biometric, Excel, pricing..." class="w-full pl-12 pr-10 py-3.5 rounded-2xl bg-surface-container border border-outline focus:border-primary focus:ring-2 focus:ring-primary/15 text-sm text-on-surface placeholder:text-on-surface-variant outline-none" /><button type="button" x-show="searchQuery.length > 0" x-cloak @click="searchQuery = ''" class="material-symbols-outlined absolute right-3.5 top-1/2 -translate-y-1/2 text-on-surface-variant hover:text-primary text-lg cursor-pointer" aria-label="Clear search">cancel</button></div>
                    <button type="button" @click="toggleAll" class="shrink-0 text-xs font-bold uppercase tracking-wider text-on-surface-variant hover:text-primary cursor-pointer flex items-center justify-center gap-1 px-2 py-2"><span class="material-symbols-outlined text-base" x-text="allOpen ? 'unfold_less' : 'unfold_more'" aria-hidden="true"></span><span x-text="allOpen ? 'Collapse all' : 'Expand all'"></span></button>
                </div>
                <div class="flex flex-wrap gap-1.5 pt-3 border-t border-outline">
                    <button type="button" @click="activeCategory = 'all'" :aria-pressed="String(activeCategory === 'all')" :class="activeCategory === 'all' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border cursor-pointer transition-colors">All</button>
                    <button type="button" @click="activeCategory = 'trial'" :aria-pressed="String(activeCategory === 'trial')" :class="activeCategory === 'trial' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border cursor-pointer transition-colors">Free trial</button>
                    <button type="button" @click="activeCategory = 'whatsapp'" :aria-pressed="String(activeCategory === 'whatsapp')" :class="activeCategory === 'whatsapp' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border cursor-pointer transition-colors">WhatsApp &amp; billing</button>
                    <button type="button" @click="activeCategory = 'hardware'" :aria-pressed="String(activeCategory === 'hardware')" :class="activeCategory === 'hardware' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border cursor-pointer transition-colors">Biometric hardware</button>
                    <button type="button" @click="activeCategory = 'migration'" :aria-pressed="String(activeCategory === 'migration')" :class="activeCategory === 'migration' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border cursor-pointer transition-colors">Excel &amp; privacy</button>
                    <button type="button" @click="activeCategory = 'multigym'" :aria-pressed="String(activeCategory === 'multigym')" :class="activeCategory === 'multigym' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="px-3.5 py-1.5 text-xs font-bold uppercase tracking-wider rounded-full border cursor-pointer transition-colors">Multi-branch</button>
                </div>
            </div>
            <div class="space-y-3 max-w-4xl mx-auto">
                <template x-for="item in faqs.filter((entry) => matches(entry))" :key="item.id">
                    <div class="paper-card" :class="isOpen(item.id) ? '!border-primary' : ''">
                        <button @click="toggle(item.id)" :aria-expanded="String(isOpen(item.id))" :aria-controls="'faq-panel-' + item.id" type="button" class="w-full p-5 sm:p-6 text-left flex items-center justify-between gap-4 cursor-pointer"><span class="flex items-center gap-3 min-w-0"><span class="w-8 h-8 rounded-full bg-primary-container/25 text-primary flex items-center justify-center text-xs font-bold tabular-nums flex-shrink-0" x-text="String(item.id).padStart(2, '0')"></span><span class="font-headline font-bold text-sm sm:text-base text-on-surface leading-snug" x-text="item.question"></span></span><span class="material-symbols-outlined text-2xl flex-shrink-0 transition-transform duration-300" :class="isOpen(item.id) ? 'rotate-180 text-primary' : ''" aria-hidden="true">expand_more</span></button>
                        <div :id="'faq-panel-' + item.id" x-show="isOpen(item.id)" x-cloak class="px-5 sm:px-6 pb-5 sm:pb-6 pt-4 text-sm text-on-surface-variant leading-relaxed border-t border-outline"><p x-text="item.answer"></p></div>
                    </div>
                </template>
                <p x-show="faqs.filter((entry) => matches(entry)).length === 0" x-cloak class="paper-card p-6 text-sm text-on-surface-variant text-center">No matching questions. Write to us below and we'll answer directly.</p>
            </div>
            <div class="paper-card p-6 sm:p-8 max-w-4xl mx-auto flex flex-col md:flex-row items-center justify-between gap-6">
                <div class="space-y-2 text-center md:text-left"><h3 class="font-headline font-bold text-xl sm:text-2xl text-on-surface">Still have a question about your setup?</h3><p class="text-on-surface-variant text-xs sm:text-sm">Talk to our team on WhatsApp or phone, Monday to Saturday.</p></div>
                <div class="flex flex-wrap items-center justify-center gap-3">
                    <a href="https://wa.me/{{ config('app.contact_whatsapp', '919265098227') }}?text=Hi%20FluxFitness%20Team%2C%20I%20have%20a%20question%20about%20biometric%20setup" target="_blank" rel="noopener" class="px-5 py-3 bg-primary-container text-on-primary-container rounded-full font-headline font-bold text-xs sm:text-sm uppercase tracking-wider flex items-center gap-2 hover:bg-primary-fixed-dim transition-colors cursor-pointer"><span class="material-symbols-outlined text-lg" aria-hidden="true">chat</span> Chat on WhatsApp</a>
                    <a href="{{ route('request-demo') }}" class="px-5 py-3 bg-white border border-outline text-primary rounded-full font-headline font-bold text-xs sm:text-sm uppercase tracking-wider hover:border-primary transition-colors cursor-pointer">Book a live demo</a>
                </div>
            </div>
        </div>
    </section>

    {{-- 11 · Contact --}}
    <section id="contact" class="py-16 sm:py-24 bg-background"
        x-data="{ activeTab: 'whatsapp', selectedTopic: 'pricing', gymName: '', customMsg: '',
            get topicText() { switch (this.selectedTopic) { case 'pricing': return 'Plan Pricing & Special Offers'; case 'biometric': return 'Biometric Machine & Gate Setup'; case 'migration': return 'Free Excel Data Migration'; case 'multigym': return 'Multi-Branch Franchise Setup'; default: return 'General Gym Inquiry'; } },
            get generatedWhatsAppUrl() { const base = 'https://wa.me/{{ config('app.contact_whatsapp', '919265098227') }}?text='; let msg = 'Hi FluxFitness Team!\n'; if (this.gymName.trim()) msg += 'I am from ' + this.gymName.trim() + '.\n'; msg += 'I want to inquire about: ' + this.topicText + '.'; if (this.customMsg.trim()) msg += '\nNote: ' + this.customMsg.trim(); return base + encodeURIComponent(msg); } }">
        <div class="container mx-auto px-4 sm:px-6 max-w-7xl space-y-12">
            <div class="max-w-3xl reveal"><h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-on-surface text-balance">Talk to our team.</h2><p class="mt-4 text-on-surface-variant text-sm sm:text-base">Book a walkthrough, ask about biometric hardware or get help moving your member sheet into FluxFitness.</p></div>
            <div class="grid lg:grid-cols-12 gap-8 lg:gap-12 items-start max-w-6xl mx-auto">
                <div class="lg:col-span-5 space-y-6">
                    <div class="paper-card p-6 space-y-4">
                        <div class="flex items-center justify-between"><span class="text-xs font-bold uppercase tracking-wider text-primary">Support desk</span><span class="px-2.5 py-0.5 rounded-full bg-surface-container text-[10px] font-bold text-on-surface-variant">Mon–Sat</span></div>
                        <h3 class="font-headline font-bold text-xl text-on-surface">WhatsApp &amp; phone assistance</h3>
                        <p class="text-on-surface-variant text-xs leading-relaxed">Talk directly with people who understand Indian gym workflows — no IVR loops.</p>
                        <div class="pt-2 flex items-center gap-2 text-xs text-on-surface-variant border-t border-outline"><span class="inline-flex items-center gap-1.5 text-primary font-bold"><span class="material-symbols-outlined text-sm" aria-hidden="true">translate</span> Hindi &amp; English</span></div>
                    </div>
                    <div class="space-y-3">
                        <a href="https://wa.me/{{ config('app.contact_whatsapp', '919265098227') }}?text=Hi%20FluxFitness%20Team%2C%20I%20would%20like%20to%20know%20more%20about%20FluxFitness%20software" target="_blank" rel="noopener" class="paper-card p-4 flex items-center justify-between group"><span class="flex items-center gap-3.5"><span class="w-11 h-11 rounded-2xl bg-primary-container/25 flex items-center justify-center group-hover:scale-110 transition-transform"><span class="material-symbols-outlined text-2xl text-primary" aria-hidden="true">chat</span></span><span><span class="block text-xs text-on-surface-variant uppercase font-bold tracking-wider">Official WhatsApp</span><span class="block font-headline font-bold text-sm text-on-surface">{{ config('app.contact_phone', '+91 92650 98227') }}</span></span></span><span class="material-symbols-outlined text-on-surface-variant group-hover:text-primary group-hover:translate-x-1 transition-all" aria-hidden="true">arrow_forward</span></a>
                        <a href="tel:{{ config('app.contact_phone', '+919265098227') }}" class="paper-card p-4 flex items-center justify-between group"><span class="flex items-center gap-3.5"><span class="w-11 h-11 rounded-2xl bg-primary-container/25 flex items-center justify-center group-hover:scale-110 transition-transform"><span class="material-symbols-outlined text-2xl text-primary" aria-hidden="true">call</span></span><span><span class="block text-xs text-on-surface-variant uppercase font-bold tracking-wider">Direct sales line</span><span class="block font-headline font-bold text-sm text-on-surface">{{ config('app.contact_phone', '+91 92650 98227') }}</span></span></span><span class="material-symbols-outlined text-on-surface-variant group-hover:text-primary group-hover:translate-x-1 transition-all" aria-hidden="true">arrow_forward</span></a>
                        <a href="mailto:{{ config('app.contact_email', 'contact.fluxfitness@gmail.com') }}" class="paper-card p-4 flex items-center justify-between group"><span class="flex items-center gap-3.5"><span class="w-11 h-11 rounded-2xl bg-primary-container/25 flex items-center justify-center group-hover:scale-110 transition-transform"><span class="material-symbols-outlined text-2xl text-primary" aria-hidden="true">mail</span></span><span><span class="block text-xs text-on-surface-variant uppercase font-bold tracking-wider">Email support</span><span class="block font-headline font-bold text-sm text-on-surface">{{ config('app.contact_email', 'contact.fluxfitness@gmail.com') }}</span></span></span><span class="material-symbols-outlined text-on-surface-variant group-hover:text-primary group-hover:translate-x-1 transition-all" aria-hidden="true">arrow_forward</span></a>
                    </div>
                </div>
                <div class="lg:col-span-7 paper-card p-6 sm:p-8 space-y-6">
                    <div class="flex items-center gap-2 pb-4 border-b border-outline" role="tablist" aria-label="Contact options">
                        <button type="button" role="tab" :aria-selected="String(activeTab === 'whatsapp')" @click="activeTab = 'whatsapp'" :class="activeTab === 'whatsapp' ? 'bg-primary text-primary-container' : 'text-on-surface-variant hover:text-on-surface hover:bg-surface-container'" class="flex-1 py-3 rounded-full text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer flex items-center justify-center gap-1.5"><span class="material-symbols-outlined text-base" aria-hidden="true">chat</span> Quick WhatsApp chat</button>
                        <button type="button" role="tab" :aria-selected="String(activeTab === 'callback')" @click="activeTab = 'callback'" :class="activeTab === 'callback' ? 'bg-primary text-primary-container' : 'text-on-surface-variant hover:text-on-surface hover:bg-surface-container'" class="flex-1 py-3 rounded-full text-xs font-bold uppercase tracking-wider transition-colors cursor-pointer flex items-center justify-center gap-1.5"><span class="material-symbols-outlined text-base" aria-hidden="true">phone_callback</span> Request callback</button>
                    </div>
                    <div x-show="activeTab === 'whatsapp'" x-cloak role="tabpanel" class="space-y-5">
                        <fieldset class="space-y-2"><legend class="text-xs font-bold uppercase tracking-wider text-on-surface-variant">1. What do you need help with?</legend><div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <button type="button" @click="selectedTopic = 'pricing'" :aria-pressed="String(selectedTopic === 'pricing')" :class="selectedTopic === 'pricing' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="p-3 rounded-2xl border text-left text-xs font-semibold cursor-pointer flex items-center gap-2 transition-colors"><span class="material-symbols-outlined text-base" aria-hidden="true">sell</span> Plan pricing &amp; discount</button>
                            <button type="button" @click="selectedTopic = 'biometric'" :aria-pressed="String(selectedTopic === 'biometric')" :class="selectedTopic === 'biometric' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="p-3 rounded-2xl border text-left text-xs font-semibold cursor-pointer flex items-center gap-2 transition-colors"><span class="material-symbols-outlined text-base" aria-hidden="true">fingerprint</span> Biometric gate sync</button>
                            <button type="button" @click="selectedTopic = 'migration'" :aria-pressed="String(selectedTopic === 'migration')" :class="selectedTopic === 'migration' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="p-3 rounded-2xl border text-left text-xs font-semibold cursor-pointer flex items-center gap-2 transition-colors"><span class="material-symbols-outlined text-base" aria-hidden="true">upload_file</span> Excel data import</button>
                            <button type="button" @click="selectedTopic = 'multigym'" :aria-pressed="String(selectedTopic === 'multigym')" :class="selectedTopic === 'multigym' ? 'bg-primary border-primary text-white' : 'bg-white border-outline text-on-surface-variant hover:border-primary/60 hover:text-on-surface'" class="p-3 rounded-2xl border text-left text-xs font-semibold cursor-pointer flex items-center gap-2 transition-colors"><span class="material-symbols-outlined text-base" aria-hidden="true">domain</span> Multi-branch setup</button>
                        </div></fieldset>
                        <div class="space-y-1.5"><label for="wa-gym-name" class="block text-xs font-bold uppercase tracking-wider text-on-surface-variant">2. Your gym name &amp; city (optional)</label><input id="wa-gym-name" type="text" x-model="gymName" placeholder="e.g. Iron Paradise Gym, Pune" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary focus:ring-2 focus:ring-primary/15 text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" /></div>
                        <div class="space-y-1.5"><label for="wa-custom-msg" class="block text-xs font-bold uppercase tracking-wider text-on-surface-variant">3. Anything else? (optional)</label><input id="wa-custom-msg" type="text" x-model="customMsg" placeholder="A short note for our team" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary focus:ring-2 focus:ring-primary/15 text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" /></div>
                        <div class="space-y-1.5"><div class="flex justify-between text-xs font-bold uppercase tracking-wider text-on-surface-variant"><span>Live WhatsApp preview</span><span class="text-primary text-xs">Ready to send</span></div><div class="border border-outline rounded-2xl p-4 space-y-2 bg-white"><div class="flex justify-between pb-1.5 border-b border-outline text-xs text-on-surface-variant"><span>To: <strong class="text-on-surface">FluxFitness support</strong></span><span class="text-primary font-bold">Draft</span></div><div class="bg-surface-container rounded-xl p-3 text-xs text-on-surface space-y-1"><p>Hi FluxFitness Team!</p><p x-show="gymName.trim()" x-cloak class="text-primary font-semibold" x-text="'I am from ' + gymName.trim() + '.'"></p><p>I want to inquire about: <strong x-text="topicText"></strong>.</p><p x-show="customMsg.trim()" x-cloak x-text="customMsg"></p></div></div></div>
                        <a :href="generatedWhatsAppUrl" target="_blank" rel="noopener" class="w-full py-4 bg-primary-container text-on-primary-container rounded-full font-headline font-bold text-sm uppercase tracking-wider flex items-center justify-center gap-2 hover:bg-primary-fixed-dim transition-colors cursor-pointer"><span class="material-symbols-outlined text-xl" aria-hidden="true">send</span> Launch WhatsApp chat now</a>
                    </div>
                    <div x-show="activeTab === 'callback'" x-cloak role="tabpanel" class="space-y-4">
                        @if (! $callbackSuccess)
                            <form wire:submit="requestCallback" class="space-y-4">
                                <div class="space-y-1.5"><label for="callback-name" class="block text-xs font-bold uppercase tracking-wider text-on-surface-variant">Your full name</label><input id="callback-name" type="text" autocomplete="name" wire:model="callbackName" placeholder="e.g. Rahul Sharma" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary focus:ring-2 focus:ring-primary/15 text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" />@error('callbackName') <p class="text-xs text-error mt-1">{{ $message }}</p> @enderror</div>
                                <div class="space-y-1.5"><label for="callback-phone" class="block text-xs font-bold uppercase tracking-wider text-on-surface-variant">Mobile number <span class="text-error">*</span></label><input id="callback-phone" type="tel" autocomplete="tel" required wire:model="callbackPhone" placeholder="+91 98200 00000" @error('callbackPhone') aria-invalid="true" aria-describedby="callback-phone-error" @enderror class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary focus:ring-2 focus:ring-primary/15 text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" />@error('callbackPhone') <p id="callback-phone-error" class="text-xs text-error mt-1">{{ $message }}</p> @enderror</div>
                                <div class="space-y-1.5"><label for="callback-gym" class="block text-xs font-bold uppercase tracking-wider text-on-surface-variant">Gym name &amp; approximate members (optional)</label><input id="callback-gym" type="text" wire:model="callbackGym" placeholder="e.g. FitZone Gym (300 members)" class="w-full px-4 py-2.5 rounded-2xl bg-surface-container border border-outline focus:border-primary focus:ring-2 focus:ring-primary/15 text-xs sm:text-sm text-on-surface placeholder:text-on-surface-variant outline-none" />@error('callbackGym') <p class="text-xs text-error mt-1">{{ $message }}</p> @enderror</div>
                                <button type="submit" wire:loading.attr="disabled" wire:target="requestCallback" :disabled="$wire.callbackSubmitting" class="w-full py-4 bg-primary text-white rounded-full font-headline font-bold text-sm uppercase tracking-wider flex items-center justify-center gap-2 hover:bg-primary-dim transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed">
                                    <span wire:loading.remove wire:target="requestCallback" class="flex items-center gap-2"><span class="material-symbols-outlined text-xl" aria-hidden="true">phone_in_talk</span> Request free callback</span>
                                    <span wire:loading.flex wire:target="requestCallback" class="flex items-center gap-2"><svg class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> Submitting request...</span>
                                </button>
                                <p class="text-xs text-on-surface-variant text-center">By submitting you agree to receive a callback from our team. We respect your privacy.</p>
                            </form>
                        @else
                            <div class="border border-primary rounded-2xl p-6 text-center space-y-3 bg-primary-container/15"><span class="material-symbols-outlined text-primary text-4xl" aria-hidden="true">check_circle</span><h4 class="font-headline font-bold text-lg text-on-surface">Callback request received.</h4><p class="text-on-surface-variant text-xs">Our team will call you during business hours, Monday to Saturday.</p><button type="button" wire:click="resetCallback" wire:loading.attr="disabled" wire:target="resetCallback" class="text-xs text-primary font-bold hover:underline cursor-pointer disabled:opacity-60"><span wire:loading.remove wire:target="resetCallback">Submit another request</span><x-loading-icon target="resetCallback" variant="text" name="Resetting" class="w-3 h-3 text-primary" /></button></div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 12 · Final CTA --}}
    <section class="py-14 sm:py-20 bg-white">
        <div class="container mx-auto px-4 sm:px-6 max-w-5xl">
            <div class="ink-plate p-8 sm:p-14 text-center space-y-6">
                <div class="space-y-4 max-w-2xl mx-auto"><h2 class="font-headline font-extrabold text-3xl sm:text-5xl leading-[1.02] tracking-[-0.04em] text-white text-balance">Ready to Run Your Gym in One System?</h2><p class="text-white/70 text-sm sm:text-base lg:text-lg">Set up your members, gate and WhatsApp reminders, then decide if it fits your gym.</p></div>
                <div class="flex justify-center">
                    <a href="{{ route('request-demo') }}" class="group w-full sm:w-auto inline-flex items-center justify-center gap-2 bg-primary-container text-on-primary-container rounded-full font-headline font-bold text-sm sm:text-base px-8 py-4 uppercase tracking-wider hover:bg-primary-fixed-dim transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-container focus-visible:ring-offset-2 focus-visible:ring-offset-primary">
                        Book a live demo
                        <span class="material-symbols-outlined text-lg group-hover:translate-x-1 transition-transform" aria-hidden="true">arrow_forward</span>
                    </a>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-xs text-white/80 font-medium pt-2">
                    <span class="inline-flex items-center gap-1.5"><span class="material-symbols-outlined text-base text-primary-container" aria-hidden="true">verified</span> 14-day free trial included</span>
                    <span class="inline-flex items-center gap-1.5"><span class="material-symbols-outlined text-base text-primary-container" aria-hidden="true">event_note</span> No credit card required</span>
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
                        "acceptedAnswer": { "@type": "Answer", "text": "You get full access to every feature for 14 days, with no credit card or upfront payment required." }
                    },
                    {
                        "@type": "Question",
                        "name": "How do WhatsApp reminders and UPI collection work?",
                        "acceptedAnswer": { "@type": "Answer", "text": "FluxFitness tracks expiry dates and sends WhatsApp reminders on the T-7, T-3 and T-1 schedule with a UPI payment link. When members pay, validity renews and a GST receipt is generated." }
                    },
                    {
                        "@type": "Question",
                        "name": "Does it connect with biometric & face turnstile gates?",
                        "acceptedAnswer": { "@type": "Answer", "text": "Yes. FluxFitness integrates with biometric brands including eSSL, Realtime, ZKTeco and Hikvision, as well as turnstile gates. Expired members are denied entry and prompted to renew. Biometric consent is collected before template capture." }
                    },
                    {
                        "@type": "Question",
                        "name": "Can we import members from Excel or other software?",
                        "acceptedAnswer": { "@type": "Answer", "text": "Use the built-in Excel/CSV importer, or share your spreadsheet with our onboarding team on WhatsApp to map member details, payment history and active membership dates." }
                    },
                    {
                        "@type": "Question",
                        "name": "Can I manage multiple branches under one account?",
                        "acceptedAnswer": { "@type": "Answer", "text": "Yes. Owners compare branch revenue, attendance and staff performance from one desk, and can configure cross-branch roaming passes so members can train at any location." }
                    },
                    {
                        "@type": "Question",
                        "name": "Is my member directory safe from staff stealing numbers?",
                        "acceptedAnswer": { "@type": "Answer", "text": "Yes. FluxFitness provides phone number masking and disables bulk Excel export rights for trainers and desk staff. Only the gym owner or super admin holds export and financial visibility rights." }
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

                // Keep the fixed garland string centred on the rail while the
                // card curve animation uses the matching phase offset.
                const garland = document.querySelector('.garland');
                if (garland) {
                    const updateGarlandShift = () => {
                        const cycleWidth = window.matchMedia('(min-width: 640px)').matches ? 2304 : 2000;
                        const garlandWidth = garland.getBoundingClientRect().width || 1;
                        const shift = ((cycleWidth - garlandWidth) / (2 * cycleWidth)) * 23;
                        garland.style.setProperty('--garland-center-shift', `${shift.toFixed(3)}s`);
                    };
                    updateGarlandShift();
                    window.addEventListener('resize', updateGarlandShift, { passive: true });
                }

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

                // Pause the garland rail while it is off screen so the hero
                // loop stops compositing for the rest of the page.
                if (garland) {
                    const garlandObserver = new IntersectionObserver((entries) => {
                        entries.forEach((entry) => {
                            garland.classList.toggle('is-offscreen', !entry.isIntersecting);
                        });
                    }, { rootMargin: '120px 0px' });
                    garlandObserver.observe(garland);
                }

                // Scroll parallax for the member journey scenes: each card's
                // distance from the viewport centre maps to -1..1.
                const journeyCards = [...document.querySelectorAll('[data-journey-card]')];
                if (journeyCards.length) {
                    let queued = false;
                    const update = () => {
                        const vh = window.innerHeight || 1;
                        journeyCards.forEach((card) => {
                            const rect = card.getBoundingClientRect();
                            const progress = Math.max(-1, Math.min(1, (rect.top + rect.height / 2 - vh / 2) / vh));
                            card.style.setProperty('--journey-progress', progress.toFixed(3));
                        });
                        queued = false;
                    };
                    window.addEventListener('scroll', () => { if (!queued) { queued = true; requestAnimationFrame(update); } }, { passive: true });
                    window.addEventListener('resize', update, { passive: true });
                    update();
                }
            })();
        </script>
    @endpush
</div>
