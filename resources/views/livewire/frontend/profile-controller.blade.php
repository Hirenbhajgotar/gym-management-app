<div x-data="{
        showSettingsModal: false,
        settingsTab: 'profile',
        showQrModal: false,
        activeQrGym: { id: null, name: '', checkinUrl: '', city: '', qrSvg: '' },
        copiedGymId: null,
        copyToClipboard(text, id) {
            if (!text) return;
            const finish = () => {
                this.copiedGymId = id;
                setTimeout(() => this.copiedGymId = null, 2000);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(finish).catch(() => this.fallbackCopy(text, finish));
            } else {
                this.fallbackCopy(text, finish);
            }
        },
        fallbackCopy(text, callback) {
            try {
                const ta = document.createElement('textarea');
                ta.value = text;
                ta.style.position = 'fixed';
                ta.style.opacity = '0';
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                if (callback) callback();
            } catch (e) {
                console.error('Copy failed', e);
            }
        }
    }"
    x-on:profile-saved.window="showSettingsModal = false"
    x-on:password-saved.window="showSettingsModal = false"
    x-on:keydown.escape.window="showSettingsModal = false; showQrModal = false"
    class="min-h-screen pt-28 pb-20 lg:pt-32 lg:pb-24 bg-background text-on-surface font-body">

    <div class="container mx-auto px-4 sm:px-6 max-w-6xl">
        @include('livewire.frontend.profile._header')

        <!-- Main 2-Column Account Workspace -->
        <div class="grid lg:grid-cols-12 gap-8 lg:gap-10 items-start">
            <!-- Left Rail: Account & Support -->
            <div class="lg:col-span-4 space-y-6 lg:sticky lg:top-28">
                @include('livewire.frontend.profile._profile_card')
            </div>

            <!-- Main Column: Subscription, Gyms, Plans & Invoices -->
            <div class="lg:col-span-8 space-y-10">
                @include('livewire.frontend.profile._subscription')
                @include('livewire.frontend.profile._gyms')
                @include('livewire.frontend.profile._plans')
                @include('livewire.frontend.profile._payments')
            </div>
        </div>
    </div>

    <!-- Modals -->
    @include('livewire.frontend.profile._settings_modal')
    @include('livewire.frontend.profile._qr_modal')
</div>
