<x-filament-panels::page>
    <div class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-col items-stretch gap-2 sm:items-end">
            <div class="flex justify-end">
                {{ $this->getAction('sendBroadcastAction') }}
            </div>

            @if (blank($this->data['template_id'] ?? null) || $this->targetCount === 0)
                <p class="flex items-start justify-start gap-2 text-left text-sm font-medium text-amber-600 dark:text-amber-400 sm:justify-end sm:text-right">
                    <x-filament::icon
                        icon="heroicon-o-exclamation-triangle"
                        class="mt-0.5 h-4 w-4 shrink-0"
                        aria-hidden="true"
                    />
                    <span>{{ $this->getSendBlockedGuidance() }}</span>
                </p>
            @endif
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('livewire:init', () => {
                Livewire.on('broadcast-sent', (event) => {
                    // You can add confetti or other success animations here
                });
            });
        </script>
    @endpush

    <x-filament-actions::modals />
</x-filament-panels::page>
