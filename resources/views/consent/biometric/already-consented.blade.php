@php
    $isStaff = ($staff ?? null) !== null;
    $recipientName = $gymMember->name ?? ($staff->name ?? '');
@endphp

<x-consent.biometric-layout
    title="Already Consented"
    :gym="$gym"
>
    <article class="overflow-hidden rounded-2xl border border-black/[0.09] bg-white shadow-[0_24px_48px_-24px_rgba(15,23,42,0.16)] dark:border-white/[0.09] dark:bg-[#141414] dark:shadow-[0_24px_48px_-20px_rgba(0,0,0,0.85)]">
        {{-- Confirmation Summary --}}
        <div class="px-6 py-8 text-center sm:px-10 sm:py-10">
            <div class="mx-auto max-w-md space-y-5">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl border border-emerald-600/25 bg-emerald-50 text-emerald-700 dark:border-emerald-400/25 dark:bg-emerald-400/10 dark:text-emerald-300">
                    <x-phosphor-shield-check class="h-8 w-8" aria-hidden="true" />
                </div>

                <div class="space-y-2.5">
                    <h1 class="consent-font-display text-2xl font-bold tracking-[-0.025em] text-[#141412] sm:text-[1.875rem] sm:leading-tight dark:text-white">
                        Consent Already Recorded
                    </h1>

                    <p class="text-sm leading-relaxed text-[#4b4a46] sm:text-[0.9375rem] dark:text-[#c9c7c3]">
                        <strong class="font-semibold text-[#141412] dark:text-white">{{ $recipientName }}</strong>,
                        your biometric consent for
                        <strong class="font-medium text-[#141412] dark:text-white">{{ $gym->name }}</strong>
                        has already been recorded.
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-center gap-2">
                    <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-600/25 bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700 dark:border-emerald-400/25 dark:bg-emerald-400/[0.08] dark:text-emerald-300">
                        <x-phosphor-check-circle class="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                        <span>Active Consent on File</span>
                    </span>

                    <span class="inline-flex items-center rounded-full border border-black/10 bg-[#f6f7f4] px-2.5 py-1 text-xs font-medium text-[#4b4a46] dark:border-white/10 dark:bg-white/[0.04] dark:text-[#c9c7c3]">
                        {{ $isStaff ? 'Staff Record' : 'Member Record' }}
                    </span>
                </div>
            </div>
        </div>

        {{-- Guidance Footer Band --}}
        <div class="border-t border-black/[0.08] bg-[#f8f9f5] px-6 py-5 sm:px-10 sm:py-6 dark:border-white/[0.08] dark:bg-[#191918]">
            <div class="mx-auto flex max-w-md items-start gap-3.5">
                <div class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-black/10 bg-white text-[#4a5e00] dark:border-white/10 dark:bg-[#111110] dark:text-[#cafd00]">
                    <x-phosphor-info class="h-4 w-4" aria-hidden="true" />
                </div>
                <div class="space-y-1 text-sm leading-relaxed text-[#4b4a46] dark:text-[#c9c7c3]">
                    <p class="font-semibold text-[#141412] dark:text-white">No further action needed</p>
                    <p>To withdraw consent or request data deletion, please contact the gym reception.</p>
                </div>
            </div>

            <p class="mt-5 text-center text-xs text-[#595854] dark:text-[#9e9c99]">
                You may safely close this page.
            </p>
        </div>
    </article>
</x-consent.biometric-layout>
