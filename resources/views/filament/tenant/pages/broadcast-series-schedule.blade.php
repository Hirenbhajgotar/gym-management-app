<style>
    /* Same scoped primary tokens the WhatsApp dashboard uses: Filament's panel
       stylesheet ships primary/danger/gray only, so semantic tones live here. */
    .wa-series-schedule {
        align-items: flex-start;
        background-color: rgba(var(--primary-50), 1);
        border: 1px solid rgba(var(--primary-200), 1);
        border-radius: 0.625rem;
        display: flex;
        gap: 0.75rem;
        padding: 0.75rem 1rem;
    }
    .dark .wa-series-schedule {
        background-color: rgba(var(--primary-950), 0.45);
        border-color: rgba(var(--primary-500), 0.3);
    }

    .wa-series-schedule-mark {
        align-items: center;
        background-color: rgba(var(--primary-100), 1);
        border-radius: 0.5rem;
        color: rgba(var(--primary-700), 1);
        display: inline-flex;
        flex: 0 0 auto;
        height: 1.75rem;
        justify-content: center;
        width: 1.75rem;
    }
    .dark .wa-series-schedule-mark {
        background-color: rgba(var(--primary-700), 0.25);
        color: rgba(var(--primary-300), 1);
    }

    .wa-series-schedule-body { min-width: 0; }
    .wa-series-schedule-label {
        color: rgba(var(--primary-700), 1);
        display: block;
        font-size: 0.6875rem;
        font-weight: 600;
    }
    .dark .wa-series-schedule-label { color: rgba(var(--primary-300), 1); }
    .wa-series-schedule-value {
        color: #111827;
        display: block;
        font-size: 0.8125rem;
        font-weight: 500;
        line-height: 1.5;
        margin-top: 0.125rem;
    }
    .dark .wa-series-schedule-value { color: #f9fafb; }
</style>

<div class="wa-series-schedule">
    <span class="wa-series-schedule-mark" aria-hidden="true">
        <x-heroicon-o-calendar-days class="w-4 h-4" />
    </span>
    <div class="wa-series-schedule-body">
        <span class="wa-series-schedule-label">Series schedule</span>
        <span class="wa-series-schedule-value">{{ $summary }}</span>
    </div>
</div>
