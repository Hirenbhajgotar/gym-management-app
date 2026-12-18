<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-gray-900">
    <div class="flex items-start gap-3">
        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400">
            <x-filament::icon icon="heroicon-o-check" class="h-5 w-5" aria-hidden="true" />
        </span>

        <div class="flex flex-col gap-1">
            @if (isset($series))
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                    Broadcast Series Created!
                </h2>

                <p class="text-sm text-gray-600 dark:text-gray-300">
                    {{ $series->template_display_name ?? 'Broadcast series' }} to {{ number_format($seriesRecipients) }} recipients.
                </p>

                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ $seriesSchedule }}
                </p>

                @if ($series->next_run_at)
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        First run {{ $series->next_run_at->format('M d, Y g:i A') }}.
                    </p>
                @else
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        No run falls within the chosen bounds, so the series is completed.
                    </p>
                @endif
            @else
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                    {{ $broadcast->status?->getLabel() ?? 'Broadcast' }}
                </h2>

                <p class="text-sm text-gray-600 dark:text-gray-300">
                    {{ $broadcast->title }} to {{ number_format($broadcast->target_count) }} recipients.
                </p>

                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Sent {{ number_format($broadcast->sent_count) }} · Failed {{ number_format($broadcast->failed_count) }} · Credits {{ number_format($broadcast->credits_used) }}
                </p>

                @if ($broadcast->scheduled_at)
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Scheduled for {{ $broadcast->scheduled_at->format('M d, Y g:i A') }}
                    </p>
                @endif
            @endif
        </div>
    </div>

    <div class="mt-4 flex flex-wrap gap-2">
        <x-filament::button wire:click="sendAnother" color="gray" icon="heroicon-o-arrow-path">
            Send another
        </x-filament::button>
    </div>
</div>
