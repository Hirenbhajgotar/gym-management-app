<div class="flex flex-col gap-2">
    <div class="flex justify-stretch">
        {{ $this->getAction('sendBroadcastAction') }}
    </div>

    @if ($this->isSendBlocked())
        <p
            class="flex items-start gap-2 text-left text-sm font-medium text-gray-600 dark:text-gray-300"
            role="status"
            aria-live="polite"
        >
            <x-filament::icon
                icon="heroicon-o-exclamation-triangle"
                class="mt-0.5 h-4 w-4 shrink-0"
                aria-hidden="true"
            />
            <span>{{ $this->getSendBlockedGuidance() }}</span>
        </p>
    @endif
</div>
