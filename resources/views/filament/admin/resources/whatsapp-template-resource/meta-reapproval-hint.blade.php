<style>
    .wa-template-reapproval-hint {
        --wa-reapproval-hint-bg: rgba(var(--info-50), 1);
        --wa-reapproval-hint-border: rgba(var(--info-200), 1);
        --wa-reapproval-hint-fg: rgba(var(--info-900), 1);
        background-color: var(--wa-reapproval-hint-bg);
        border: 1px solid var(--wa-reapproval-hint-border);
        border-radius: 0.5rem;
        color: var(--wa-reapproval-hint-fg);
        font-size: 0.875rem;
        line-height: 1.25rem;
        padding: 0.75rem;
    }
    .dark .wa-template-reapproval-hint {
        --wa-reapproval-hint-bg: rgba(var(--info-950), 0.4);
        --wa-reapproval-hint-border: rgba(var(--info-500), 0.3);
        --wa-reapproval-hint-fg: rgba(var(--info-300), 1);
    }
</style>

<div id="template-meta-reapproval-hint" class="wa-template-reapproval-hint">
    {{ $hint }}
</div>
