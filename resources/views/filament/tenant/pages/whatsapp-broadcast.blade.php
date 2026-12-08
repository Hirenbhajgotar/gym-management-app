<x-filament-panels::page>
    <div class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-end">
            @if (blank($this->data['template_id'] ?? null) || $this->targetCount === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ $this->getSendBlockedGuidance() }}
                </p>
            @endif

            {{ $this->getAction('sendBroadcastAction') }}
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
