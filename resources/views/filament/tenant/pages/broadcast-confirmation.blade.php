<div class="flex flex-col gap-4 text-sm">
    <div class="flex flex-col gap-1">
        <p class="text-gray-700 dark:text-gray-200">
            <span class="font-semibold">Recipients:</span> {{ $recipients }}
        </p>
        <p class="text-gray-700 dark:text-gray-200">
            <span class="font-semibold">Excluded:</span> {{ $excluded }} recipient(s)
        </p>
        <p class="text-gray-700 dark:text-gray-200">
            <span class="font-semibold">Template:</span> {{ $template }}
        </p>
        <p class="text-gray-700 dark:text-gray-200">
            <span class="font-semibold">Schedule:</span> {{ $schedule }}
        </p>
        @if ($is_recurring)
            <p class="text-gray-600 dark:text-gray-300">
                Runs use the app timezone and may start up to five minutes after the chosen time.
            </p>
        @endif
        <p class="text-gray-700 dark:text-gray-200">{{ $billing }}</p>
    </div>

    @if ($is_now)
        <p class="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm font-medium text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
            <x-filament::icon
                icon="heroicon-o-exclamation-triangle"
                class="mt-0.5 h-4 w-4 shrink-0"
                aria-hidden="true"
            />
            <span>This will send immediately and cannot be undone.</span>
        </p>
    @elseif ($schedule === 'Not scheduled yet')
        <p class="flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-medium text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
            <x-filament::icon
                icon="heroicon-o-clock"
                class="mt-0.5 h-4 w-4 shrink-0"
                aria-hidden="true"
            />
            <span>Choose a date and time before scheduling this broadcast.</span>
        </p>
    @else
        <p class="flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm font-medium text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
            <x-filament::icon
                icon="heroicon-o-clock"
                class="mt-0.5 h-4 w-4 shrink-0"
                aria-hidden="true"
            />
            <span>This will be scheduled for {{ $schedule }}.</span>
        </p>
    @endif
</div>
