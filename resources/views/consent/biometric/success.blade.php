@php
    $isStaff = ($staff ?? null) !== null;
    $recipientName = $gymMember->name ?? ($staff->name ?? '');
@endphp

<x-consent.biometric-layout
    title="Consent Recorded"
    :gym="$gym"
>
    <article class="overflow-hidden rounded-2xl border border-black/[0.09] bg-white shadow-[0_24px_48px_-24px_rgba(15,23,42,0.16)] dark:border-white/[0.09] dark:bg-[#141414] dark:shadow-[0_24px_48px_-20px_rgba(0,0,0,0.85)]">
        {{-- Confirmation Summary --}}
        <div class="px-6 py-8 text-center sm:px-10 sm:py-10">
            <div class="mx-auto max-w-md space-y-5">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-600/25 bg-emerald-50 text-emerald-700 dark:border-emerald-400/25 dark:bg-emerald-400/10 dark:text-emerald-300">
                    <x-phosphor-check-circle class="h-8 w-8" aria-hidden="true" />
                </div>

                <div class="space-y-2.5">
                    <h1 class="consent-font-display text-2xl font-bold tracking-[-0.025em] text-[#141412] sm:text-[1.875rem] sm:leading-tight dark:text-white">
                        Consent Recorded
                    </h1>

                    <p class="text-sm leading-relaxed text-[#4b4a46] sm:text-[0.9375rem] dark:text-[#c9c7c3]">
                        Thank you, <strong class="font-semibold text-[#141412] dark:text-white">{{ $recipientName }}</strong>.
                        Your biometric consent has been securely recorded for
                        <strong class="font-medium text-[#141412] dark:text-white">{{ $gym->name }}</strong>.
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-600/25 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 dark:border-emerald-400/25 dark:bg-emerald-400/[0.08] dark:text-emerald-300">
                        <x-phosphor-shield-check class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                        <span>Authorization Confirmed</span>
                    </span>

                    <span class="inline-flex items-center rounded-full border border-black/10 bg-[#f6f7f4] px-2.5 py-1 text-xs font-medium text-[#4b4a46] dark:border-white/10 dark:bg-white/[0.04] dark:text-[#c9c7c3]">
                        {{ $isStaff ? 'Staff Record' : 'Member Record' }}
                    </span>
                </div>
            </div>
        </div>

        {{-- Next Steps Band --}}
        <div class="border-t border-black/[0.08] bg-[#f8f9f5] px-6 py-5 sm:px-10 sm:py-6 dark:border-white/[0.08] dark:bg-[#191918]">
            <div class="mx-auto max-w-md space-y-4">
                <h2 class="consent-font-display text-xs font-semibold tracking-wider text-[#595854] uppercase dark:text-[#9e9c99]">
                    What happens next
                </h2>

                <div class="divide-y divide-black/[0.08] dark:divide-white/[0.08]">
                    <div class="flex items-start gap-3.5 pb-3.5">
                        <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[#84a600]/35 bg-[#cafd00]/25 text-[#364700] dark:border-[#cafd00]/25 dark:bg-[#cafd00]/10 dark:text-[#cafd00]">
                            <x-phosphor-fingerprint class="h-4 w-4" aria-hidden="true" />
                        </div>
                        <p class="text-sm leading-relaxed text-[#2c2b28] dark:text-[#e3e2de]">
                            You can now proceed with biometric enrollment at the gym.
                        </p>
                    </div>

                    <div class="flex items-start gap-3.5 pt-3.5">
                        <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-emerald-600/25 bg-emerald-50 text-emerald-700 dark:border-emerald-400/25 dark:bg-emerald-400/10 dark:text-emerald-300">
                            <x-phosphor-shield-check class="h-4 w-4" aria-hidden="true" />
                        </div>
                        <p class="text-sm leading-relaxed text-[#4b4a46] dark:text-[#c9c7c3]">
                            To withdraw consent at any time, please contact the reception.
                        </p>
                    </div>
                </div>

                <p class="pt-1 text-center text-xs text-[#595854] dark:text-[#9e9c99]">
                    You may safely close this page.
                </p>
            </div>
        </div>
    </article>
</x-consent.biometric-layout>
