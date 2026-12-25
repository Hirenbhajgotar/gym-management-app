<!-- Account & Security Settings Modal -->
<div x-show="showSettingsModal"
    x-cloak
    role="dialog"
    aria-modal="true"
    aria-labelledby="settings-modal-title"
    class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6 overflow-y-auto"
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="opacity-0"
    x-transition:enter-end="opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="opacity-100"
    x-transition:leave-end="opacity-0">

    <!-- Forest Scrim Backdrop -->
    <div class="fixed inset-0 bg-primary/45 backdrop-blur-[2px]"
        @click="showSettingsModal = false" aria-hidden="true"></div>

    <!-- Modal Dialog Container -->
    <div class="relative w-full max-w-lg bg-white border border-outline rounded-[24px] shadow-[0_24px_60px_-24px_rgba(22,53,31,0.45)] overflow-hidden z-10 my-8"
        x-show="showSettingsModal"
        x-data="{ showCurrent: false, showNew: false, showConfirm: false }"
        x-transition:enter="transition ease-out duration-200 transform"
        x-transition:enter-start="opacity-0 scale-95 translate-y-2"
        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
        x-transition:leave="transition ease-in duration-150 transform"
        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
        x-transition:leave-end="opacity-0 scale-95 translate-y-2"
        @click.stop>

        <!-- Header -->
        <div class="px-6 pt-6 pb-4 border-b border-outline space-y-4">
            <div class="flex items-start justify-between gap-4">
                <div class="space-y-0.5 min-w-0">
                    <h3 id="settings-modal-title" class="font-headline font-bold text-lg text-primary">Account settings</h3>
                    <p class="text-xs text-on-surface-variant">Update your contact details or change your password.</p>
                </div>

                <button @click="showSettingsModal = false" type="button"
                    aria-label="Close settings modal"
                    class="h-9 w-9 inline-flex items-center justify-center rounded-full text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors cursor-pointer shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">close</span>
                </button>
            </div>

            <!-- Tabs -->
            <div role="tablist" aria-label="Settings tabs" class="flex gap-5 -mb-4">
                <button @click="settingsTab = 'profile'" type="button" role="tab" :aria-selected="String(settingsTab === 'profile')"
                    class="pb-3 text-sm font-medium border-b-2 transition-colors cursor-pointer focus-visible:outline-none"
                    :class="settingsTab === 'profile' ? 'border-primary text-primary' : 'border-transparent text-on-surface-variant hover:text-primary'">
                    Profile
                </button>
                <button @click="settingsTab = 'security'" type="button" role="tab" :aria-selected="String(settingsTab === 'security')"
                    class="pb-3 text-sm font-medium border-b-2 transition-colors cursor-pointer focus-visible:outline-none"
                    :class="settingsTab === 'security' ? 'border-primary text-primary' : 'border-transparent text-on-surface-variant hover:text-primary'">
                    Password
                </button>
            </div>
        </div>

        <!-- Body -->
        <div class="p-6">
            <!-- Profile Tab -->
            <div x-show="settingsTab === 'profile'" role="tabpanel">
                <form wire:submit="updateProfile" class="space-y-4">
                    <div class="space-y-1.5">
                        <label for="profile-name" class="block text-sm font-medium text-on-surface">
                            Full name <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <input id="profile-name" type="text" wire:model="name" autocomplete="name" maxlength="255"
                            @error('name') aria-invalid="true" aria-describedby="profile-name-error" @enderror
                            class="w-full px-4 py-3 bg-surface-container-low/60 border rounded-2xl text-on-surface text-base sm:text-sm outline-none focus:outline-none focus-visible:outline-none focus:ring-0 focus:bg-white transition-colors placeholder:text-on-surface-variant/60 {{ $errors->has('name') ? 'border-danger focus:border-danger' : 'border-outline focus:border-primary' }}"
                            placeholder="Enter your full name" required>
                        @error('name')
                            <p id="profile-name-error" role="alert" class="text-xs text-danger font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1.5">
                        <label for="profile-phone" class="block text-sm font-medium text-on-surface">
                            Phone / WhatsApp number
                        </label>
                        <input id="profile-phone" type="tel" wire:model="phone" autocomplete="tel" inputmode="tel" maxlength="20"
                            aria-describedby="profile-phone-hint{{ $errors->has('phone') ? ' profile-phone-error' : '' }}"
                            @error('phone') aria-invalid="true" @enderror
                            class="w-full px-4 py-3 bg-surface-container-low/60 border rounded-2xl text-on-surface text-base sm:text-sm outline-none focus:outline-none focus-visible:outline-none focus:ring-0 focus:bg-white transition-colors placeholder:text-on-surface-variant/60 tabular-nums {{ $errors->has('phone') ? 'border-danger focus:border-danger' : 'border-outline focus:border-primary' }}"
                            placeholder="+91 98765 43210">
                        <p id="profile-phone-hint" class="text-xs text-on-surface-variant">Optional. Up to 20 characters, including country code.</p>
                        @error('phone')
                            <p id="profile-phone-error" role="alert" class="text-xs text-danger font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="pt-4 flex items-center justify-end gap-2.5 border-t border-outline-variant">
                        <button @click="showSettingsModal = false" type="button"
                            class="px-4 py-2.5 rounded-full text-sm font-medium text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="updateProfile"
                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-semibold text-sm rounded-full transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
                            <span wire:loading.remove wire:target="updateProfile">Save changes</span>
                            <span wire:loading.flex wire:target="updateProfile" class="items-center gap-2">
                                <svg class="w-4 h-4 animate-spin text-on-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>Saving…</span>
                            </span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Password Tab -->
            <div x-show="settingsTab === 'security'" role="tabpanel">
                <form wire:submit="updatePassword" class="space-y-4">
                    <div class="space-y-1.5">
                        <label for="current-password" class="block text-sm font-medium text-on-surface">
                            Current password <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <div class="relative">
                            <input id="current-password" :type="showCurrent ? 'text' : 'password'" wire:model="current_password" autocomplete="current-password"
                                @error('current_password') aria-invalid="true" aria-describedby="current-password-error" @enderror
                                class="w-full pl-4 pr-11 py-3 bg-surface-container-low/60 border rounded-2xl text-on-surface text-base sm:text-sm outline-none focus:outline-none focus-visible:outline-none focus:ring-0 focus:bg-white transition-colors placeholder:text-on-surface-variant/60 {{ $errors->has('current_password') ? 'border-danger focus:border-danger' : 'border-outline focus:border-primary' }}"
                                placeholder="Enter current password" required>
                            <button type="button" @click="showCurrent = !showCurrent"
                                :aria-label="showCurrent ? 'Hide current password' : 'Show current password'"
                                :aria-pressed="String(showCurrent)"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 h-8 w-8 inline-flex items-center justify-center rounded-full text-on-surface-variant hover:text-primary transition-colors cursor-pointer">
                                <span class="material-symbols-outlined text-lg" x-text="showCurrent ? 'visibility_off' : 'visibility'" aria-hidden="true"></span>
                            </button>
                        </div>
                        @error('current_password')
                            <p id="current-password-error" role="alert" class="text-xs text-danger font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1.5">
                        <label for="new-password" class="block text-sm font-medium text-on-surface">
                            New password <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <div class="relative">
                            <input id="new-password" :type="showNew ? 'text' : 'password'" wire:model="password" autocomplete="new-password" minlength="8"
                                aria-describedby="new-password-hint{{ $errors->has('password') ? ' new-password-error' : '' }}"
                                @error('password') aria-invalid="true" @enderror
                                class="w-full pl-4 pr-11 py-3 bg-surface-container-low/60 border rounded-2xl text-on-surface text-base sm:text-sm outline-none focus:outline-none focus-visible:outline-none focus:ring-0 focus:bg-white transition-colors placeholder:text-on-surface-variant/60 {{ $errors->has('password') ? 'border-danger focus:border-danger' : 'border-outline focus:border-primary' }}"
                                placeholder="Minimum 8 characters" required>
                            <button type="button" @click="showNew = !showNew"
                                :aria-label="showNew ? 'Hide new password' : 'Show new password'"
                                :aria-pressed="String(showNew)"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 h-8 w-8 inline-flex items-center justify-center rounded-full text-on-surface-variant hover:text-primary transition-colors cursor-pointer">
                                <span class="material-symbols-outlined text-lg" x-text="showNew ? 'visibility_off' : 'visibility'" aria-hidden="true"></span>
                            </button>
                        </div>
                        <p id="new-password-hint" class="text-xs text-on-surface-variant">Must be at least 8 characters. Updating signs out other devices.</p>
                        @error('password')
                            <p id="new-password-error" role="alert" class="text-xs text-danger font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-1.5">
                        <label for="confirm-password" class="block text-sm font-medium text-on-surface">
                            Confirm new password <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <div class="relative">
                            <input id="confirm-password" :type="showConfirm ? 'text' : 'password'" wire:model="password_confirmation" autocomplete="new-password" minlength="8"
                                @error('password_confirmation') aria-invalid="true" aria-describedby="confirm-password-error" @enderror
                                class="w-full pl-4 pr-11 py-3 bg-surface-container-low/60 border rounded-2xl text-on-surface text-base sm:text-sm outline-none focus:outline-none focus-visible:outline-none focus:ring-0 focus:bg-white transition-colors placeholder:text-on-surface-variant/60 {{ $errors->has('password_confirmation') ? 'border-danger focus:border-danger' : 'border-outline focus:border-primary' }}"
                                placeholder="Repeat new password" required>
                            <button type="button" @click="showConfirm = !showConfirm"
                                :aria-label="showConfirm ? 'Hide confirmed password' : 'Show confirmed password'"
                                :aria-pressed="String(showConfirm)"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 h-8 w-8 inline-flex items-center justify-center rounded-full text-on-surface-variant hover:text-primary transition-colors cursor-pointer">
                                <span class="material-symbols-outlined text-lg" x-text="showConfirm ? 'visibility_off' : 'visibility'" aria-hidden="true"></span>
                            </button>
                        </div>
                        @error('password_confirmation')
                            <p id="confirm-password-error" role="alert" class="text-xs text-danger font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="pt-4 flex items-center justify-end gap-2.5 border-t border-outline-variant">
                        <button @click="showSettingsModal = false" type="button"
                            class="px-4 py-2.5 rounded-full text-sm font-medium text-on-surface-variant hover:text-primary hover:bg-surface-container transition-colors cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="updatePassword"
                            class="inline-flex items-center justify-center gap-2 px-5 py-2.5 bg-primary-container hover:bg-primary-fixed-dim text-on-primary-container font-semibold text-sm rounded-full transition-colors cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary focus-visible:ring-offset-2">
                            <span wire:loading.remove wire:target="updatePassword">Update password</span>
                            <span wire:loading.flex wire:target="updatePassword" class="items-center gap-2">
                                <svg class="w-4 h-4 animate-spin text-on-primary-container" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>Updating…</span>
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
