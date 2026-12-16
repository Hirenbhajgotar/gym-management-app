<style>
    .wa-template-readonly-hint {
        --wa-readonly-hint-bg: rgba(var(--warning-50), 1);
        --wa-readonly-hint-border: rgba(var(--warning-200), 1);
        --wa-readonly-hint-fg: rgba(var(--warning-900), 1);
        background-color: var(--wa-readonly-hint-bg);
        border: 1px solid var(--wa-readonly-hint-border);
        border-radius: 0.5rem;
        color: var(--wa-readonly-hint-fg);
        font-size: 0.875rem;
        line-height: 1.25rem;
        padding: 0.75rem;
    }
    .dark .wa-template-readonly-hint {
        --wa-readonly-hint-bg: rgba(var(--warning-950), 0.4);
        --wa-readonly-hint-border: rgba(var(--warning-500), 0.3);
        --wa-readonly-hint-fg: rgba(var(--warning-300), 1);
    }
</style>

<div id="template-content-read-only-hint" class="wa-template-readonly-hint">
    {{ $hint }}
</div>
