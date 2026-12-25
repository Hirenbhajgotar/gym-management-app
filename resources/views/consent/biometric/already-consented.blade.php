@php
    $isStaff = ($staff ?? null) !== null;
    $recipientName = $gymMember->name ?? ($staff->name ?? '');
@endphp

<x-consent.biometric-layout
    title="Already Consented"
    :gym="$gym"
>
    <div class="space-y-6">
        {{-- Physical Cleared Forest Pass --}}
        <article class="rounded-[28px] bg-primary p-8 text-[#FBFAF6] sm:p-10">
            {{-- Top lanyard slot & stamped "ON FILE" seal --}}
            <div class="flex items-start justify-between gap-6">
                <div class="mt-1 h-2.5 w-12 rounded-full bg-[#FBFAF6]/20 ring-1 ring-inset ring-white/15" aria-hidden="true"></div>

                <div
                    aria-hidden="true"
                    class="stamp-in flex h-20 w-20 shrink-0 -rotate-12 flex-col items-center justify-center rounded-full border-2 border-primary-container text-primary-container"
                >
                    <x-phosphor-check class="h-6 w-6" />
                    <span class="consent-font-display text-xs font-extrabold tracking-wide uppercase">On file</span>
                </div>
            </div>

            {{-- Primary Message (stated once, no redundant table) --}}
            <div class="mt-8 max-w-md space-y-3">
                <h1 class="consent-font-display text-3xl font-extrabold tracking-tight text-[#FBFAF6] sm:text-4xl">
                    Already cleared for entry<span class="text-primary-container">.</span>
                </h1>

                <p class="text-base leading-relaxed text-[#FBFAF6]/80">
                    <strong class="font-semibold text-[#FBFAF6]">{{ $recipientName }}</strong>,
                    your biometric consent for
                    <strong class="font-semibold text-[#FBFAF6]">{{ $gym->name }}</strong>
                    is already active. There's nothing left to sign.
                </p>
            </div>

            {{-- Pass Barcode Footer --}}
            <div class="mt-10 flex items-center justify-between gap-4 border-t border-white/15 pt-6">
                <svg class="h-7 w-28 text-[#FBFAF6]/40" viewBox="0 0 112 28" fill="currentColor" aria-hidden="true" focusable="false">
                    <rect x="0" y="0" width="3" height="28" rx="1" />
                    <rect x="6" y="0" width="1.5" height="28" rx="0.75" />
                    <rect x="11" y="0" width="4" height="28" rx="1" />
                    <rect x="19" y="0" width="2" height="28" rx="1" />
                    <rect x="24" y="0" width="1.5" height="28" rx="0.75" />
                    <rect x="29" y="0" width="5" height="28" rx="1" />
                    <rect x="38" y="0" width="2" height="28" rx="1" />
                    <rect x="43" y="0" width="3" height="28" rx="1" />
                    <rect x="50" y="0" width="1.5" height="28" rx="0.75" />
                    <rect x="55" y="0" width="4.5" height="28" rx="1" />
                    <rect x="63" y="0" width="2" height="28" rx="1" />
                    <rect x="69" y="0" width="3" height="28" rx="1" />
                    <rect x="75" y="0" width="1.5" height="28" rx="0.75" />
                    <rect x="80" y="0" width="5" height="28" rx="1" />
                    <rect x="89" y="0" width="2" height="28" rx="1" />
                    <rect x="94" y="0" width="3.5" height="28" rx="1" />
                    <rect x="101" y="0" width="1.5" height="28" rx="0.75" />
                    <rect x="106" y="0" width="6" height="28" rx="1" />
                </svg>

                <span class="consent-font-display text-sm font-bold tracking-tight text-primary-container">
                    {{ $isStaff ? 'Staff pass' : 'Member pass' }}
                </span>
            </div>
        </article>

        {{-- Quiet Withdrawal Note on Ivory Ground --}}
        <p class="px-1 text-sm leading-relaxed text-on-surface-variant">
            To withdraw consent or request deletion of your biometric data, contact
            <span class="font-medium text-on-surface">{{ $gym->name }}</span> reception.
            You can safely close this page.
        </p>
    </div>
</x-consent.biometric-layout>
