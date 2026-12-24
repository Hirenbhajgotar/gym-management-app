<!-- Gym Branches — Ruled List inside a single paper card (zero nested boxes) -->
<section id="your-gyms" aria-labelledby="your-gyms-heading" class="space-y-4">
    <div class="flex items-baseline justify-between gap-3">
        <h2 id="your-gyms-heading" class="font-headline font-bold text-lg text-primary">Your gyms</h2>
        <span class="text-xs font-medium text-on-surface-variant tabular-nums">
            {{ $this->totalGymsCount }} {{ \Illuminate\Support\Str::plural('branch', $this->totalGymsCount) }}
        </span>
    </div>

    @if ($this->user->gyms->count() > 0)
        <div class="paper-card divide-y divide-outline">
            @foreach ($this->user->gyms as $gym)
                @php
                    $gymDashboardUrl = '#';
                    $gymDashboardText = 'Open dashboard';
                    $isActive = (bool) ($gym->pivot->active ?? true);

                    $pivotRole = $gym->pivot->role ?? null;
                    if ($this->user->hasRole('gym_owner') || $pivotRole === 'gym_owner') {
                        $gymDashboardUrl = route('filament.admin.pages.dashboard', ['tenant' => $gym->slug]);
                        $gymDashboardText = 'Admin dashboard';
                    } elseif ($this->user->hasAnyRole(['manager', 'receptionist']) || in_array($pivotRole, ['manager', 'receptionist'], true)) {
                        $gymDashboardUrl = route('filament.staff.pages.dashboard', ['tenant' => $gym->slug]);
                        $gymDashboardText = 'Staff dashboard';
                    } elseif ($gym->slug) {
                        $gymDashboardUrl = route('filament.admin.pages.dashboard', ['tenant' => $gym->slug]);
                    }

                    $hasQrToken = filled($gym->qr_code_token);
                    $checkinUrl = $hasQrToken ? $gym->getCheckInQrCodeUrl() : null;
                    $qrSvg = $hasQrToken ? $gym->getCheckInQrCodeSvg() : null;
                    $cityName = $gym->address->city->name ?? 'Location not set';
                @endphp

                <div wire:key="gym-{{ $gym->id }}" class="p-5 sm:p-6 flex flex-col gap-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="space-y-1 min-w-0">
                            <div class="flex items-center gap-2.5 flex-wrap">
                                <h3 class="font-headline font-bold text-base text-primary">{{ $gym->name }}</h3>
                                <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $isActive ? 'bg-success-container text-on-success-container' : 'bg-surface-container-high text-on-surface-variant' }}">
                                    {{ $isActive ? 'Active' : 'Inactive' }}
                                </span>
                            </div>
                            <p class="text-xs text-on-surface-variant flex flex-wrap items-center gap-x-3 gap-y-1 tabular-nums">
                                <span class="inline-flex items-center gap-1">
                                    <span class="material-symbols-outlined text-sm" aria-hidden="true">location_on</span>
                                    {{ $cityName }}
                                </span>
                                <span>{{ $gym->members_count ?? 0 }} members</span>
                                <span>{{ $gym->users_count ?? 0 }} staff</span>
                                <span>{{ $gym->biometric_devices_count ?? 0 }} gates</span>
                            </p>
                        </div>

                        @if ($gymDashboardUrl !== '#' && $this->user->status === \App\Enums\UserStatus::ACTIVE)
                            <a href="{{ $gymDashboardUrl }}"
                                class="inline-flex items-center justify-center gap-1.5 bg-primary hover:bg-primary-dim text-on-primary font-medium text-sm px-4 py-2 rounded-full transition-colors shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
                                <span>{{ $gymDashboardText }}</span>
                                <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_forward</span>
                            </a>
                        @endif
                    </div>

                    @if ($hasQrToken && $checkinUrl)
                        <div class="flex flex-wrap items-center gap-x-5 gap-y-2 pt-3 border-t border-outline-variant text-xs font-medium">
                            <button type="button"
                                @click="copyToClipboard(@js($checkinUrl), {{ $gym->id }})"
                                class="inline-flex items-center gap-1.5 text-primary hover:text-primary-dim cursor-pointer transition-colors focus-visible:outline-none focus-visible:underline">
                                <span class="material-symbols-outlined text-base" x-text="copiedGymId === {{ $gym->id }} ? 'check_circle' : 'link'" aria-hidden="true"></span>
                                <span x-text="copiedGymId === {{ $gym->id }} ? 'Link copied' : 'Copy check-in link'"></span>
                            </button>

                            <button type="button"
                                @click="activeQrGym = { id: {{ $gym->id }}, name: @js($gym->name), checkinUrl: @js($checkinUrl), city: @js($cityName), qrSvg: @js($qrSvg) }; showQrModal = true"
                                class="inline-flex items-center gap-1.5 text-primary hover:text-primary-dim cursor-pointer transition-colors focus-visible:outline-none focus-visible:underline">
                                <span class="material-symbols-outlined text-base" aria-hidden="true">qr_code_2</span>
                                <span>View attendance QR</span>
                            </button>
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="paper-card p-8 text-center">
            <p class="text-sm text-on-surface-variant">No gym branches are registered under this account yet.</p>
        </div>
    @endif
</section>
