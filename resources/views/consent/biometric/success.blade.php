@php
    $isStaff = ($staff ?? null) !== null;
    $recipientName = $gymMember->name ?? ($staff->name ?? '');
@endphp

<x-consent.biometric-layout
    title="Consent Recorded"
    :gym="$gym"
>
    <article class="overflow-hidden rounded-2xl border border-white/[0.09] bg-[#141414] shadow-[0_24px_48px_-20px_rgba(0,0,0,0.85)]">
        {{-- Confirmation Summary --}}
        <div class="px-6 py-8 text-center sm:px-10 sm:py-10">
            <div class="mx-auto max-w-md space-y-5">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-400/25 bg-emerald-400/10 text-emerald-300">
                    <x-phosphor-check-circle class="h-8 w-8" aria-hidden="true" />
                </div>

                <div class="space-y-2.5">
                    <h1 class="consent-font-display text-2xl font-bold tracking-[-0.025em] text-white sm:text-[1.875rem] sm:leading-tight">
                        Consent Recorded
                    </h1>

                    <p class="text-sm leading-relaxed text-[#c9c7c3] sm:text-[0.9375rem]">
                        Thank you, <strong class="font-semibold text-white">{{ $recipientName }}</strong>.
                        Your biometric consent has been securely recorded for
                        <strong class="font-medium text-white">{{ $gym->name }}</strong>.
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/25 bg-emerald-400/[0.08] px-3 py-1 text-xs font-semibold text-emerald-300">
                        <x-phosphor-shield-check class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                        <span>Authorization Confirmed</span>
                    </span>

                    <span class="inline-flex items-center rounded-full border border-white/10 bg-white/[0.04] px-2.5 py-1 text-xs font-medium text-[#c9c7c3]">
                        {{ $isStaff ? 'Staff Record' : 'Member Record' }}
                    </span>
                </div>
            </div>
        </div>

        {{-- Next Steps Band --}}
        <div class="border-t border-white/[0.08] bg-[#191918] px-6 py-5 sm:px-10 sm:py-6">
            <div class="mx-auto max-w-md space-y-4">
                <h2 class="consent-font-display text-xs font-semibold tracking-wider text-[#9e9c99] uppercase">
                    What happens next
                </h2>

                <div class="divide-y divide-white/[0.08]">
                    <div class="flex items-start gap-3.5 pb-3.5">
                        <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[#cafd00]/25 bg-[#cafd00]/10 text-[#cafd00]">
                            <x-phosphor-fingerprint class="h-4 w-4" aria-hidden="true" />
                        </div>
                        <p class="text-sm leading-relaxed text-[#e3e2de]">
                            You can now proceed with biometric enrollment at the gym.
                        </p>
                    </div>

                    <div class="flex items-start gap-3.5 pt-3.5">
                        <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-emerald-400/25 bg-emerald-400/10 text-emerald-300">
                            <x-phosphor-shield-check class="h-4 w-4" aria-hidden="true" />
                        </div>
                        <p class="text-sm leading-relaxed text-[#c9c7c3]">
                            To withdraw consent at any time, please contact the reception.
                        </p>
                    </div>
                </div>

                <p class="pt-1 text-center text-xs text-[#9e9c99]">
                    You may safely close this page.
                </p>
            </div>
        </div>
    </article>
</x-consent.biometric-layout>
