<!-- Gym QR Code Preview Modal -->
<div x-show="showQrModal"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="qr-modal-title"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 overflow-y-auto"
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0">

    <!-- Forest Scrim Backdrop -->
    <div class="fixed inset-0 bg-primary/45 backdrop-blur-[2px]"
        @click="showQrModal = false" aria-hidden="true"></div>

    <!-- Modal Dialog Container -->
    <div class="relative w-full max-w-sm bg-white border border-outline rounded-[24px] shadow-[0_24px_60px_-24px_rgba(22,53,31,0.45)] overflow-hidden z-10 my-8 text-center"
        x-show="showQrModal"
        x-transition:enter="transition ease-out duration-200 transform"
        x-transition:enter-start="opacity-0 scale-95 translate-y-2"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150 transform"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-95 translate-y-2"
        @click.stop>

        <!-- Header -->
        <div class="px-6 py-5 border-b border-outline flex items-start justify-between gap-3 text-left">
            <div class="min-w-0">
                <h3 id="qr-modal-title" class="font-headline font-bold text-base text-primary truncate" x-text="(activeQrGym.name || 'Gym') + ' QR'"></h3>
                <p class="text-xs text-on-surface-variant truncate" x-show="activeQrGym.city" x-text="activeQrGym.city"></p>
            </div>
            <button @click="showQrModal = false" type="button"
                aria-label="Close QR modal"
                class="h-9 w-9 inline-flex items-center justify-center rounded-full text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors cursor-pointer shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                <span class="material-symbols-outlined text-lg" aria-hidden="true">close</span>
            </button>
        </div>

        <!-- Content (single clean QR frame, zero nested boxes) -->
        <div class="p-6 space-y-5">
            <div class="mx-auto w-52 h-52 p-3 rounded-2xl border border-outline bg-white flex items-center justify-center">
                <div x-show="activeQrGym.qrSvg" x-html="activeQrGym.qrSvg" class="w-full h-full flex items-center justify-center [&>svg]:w-full [&>svg]:h-full [&>svg]:object-contain"></div>
                <div x-show="!activeQrGym.qrSvg" class="text-on-surface-variant text-xs font-medium">
                    Generating QR code…
                </div>
            </div>

            <p class="text-xs text-on-surface-variant leading-relaxed">
                Display this code at your front desk or turnstile for member check-ins.
            </p>

            <div class="flex items-center gap-2.5">
                <button type="button"
                    @click="copyToClipboard(activeQrGym.checkinUrl, activeQrGym.id)"
                    class="flex-1 inline-flex items-center justify-center gap-1.5 py-2.5 px-4 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-semibold text-sm rounded-full cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
                    <span class="material-symbols-outlined text-base" x-text="copiedGymId === activeQrGym.id ? 'check' : 'link'" aria-hidden="true"></span>
                    <span x-text="copiedGymId === activeQrGym.id ? 'Copied' : 'Copy link'"></span>
                </button>
                <button @click="showQrModal = false" type="button"
                    class="px-4 py-2.5 rounded-full text-sm font-medium text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors cursor-pointer">
                    Done
                </button>
            </div>
        </div>
    </div>
</div>
