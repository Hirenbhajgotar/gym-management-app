{{-- Filament pages load only the panel stylesheet, so the template form's
    WhatsApp-specific palette lives here with prefixed selectors and .dark rules.
    Rendered once from WhatsAppTemplateResource::form(). --}}
<style>
    /* Category guide callouts */
    .wa-tpl-guide {
        align-items: flex-start;
        background-color: var(--wa-tpl-guide-bg);
        border: 1px solid var(--wa-tpl-guide-border);
        border-radius: 0.75rem;
        display: flex;
        gap: 0.875rem;
        padding: 1rem;
    }
    .wa-tpl-guide--success {
        --wa-tpl-guide-bg: rgba(var(--success-50), 1);
        --wa-tpl-guide-border: rgba(var(--success-200), 1);
        --wa-tpl-guide-title: rgba(var(--success-800), 1);
        --wa-tpl-guide-note: rgba(var(--success-700), 1);
        --wa-tpl-guide-icon-bg: rgba(var(--success-100), 1);
        --wa-tpl-guide-icon-fg: rgba(var(--success-700), 1);
        --wa-tpl-guide-body: #374151;
        --wa-tpl-guide-rule: rgba(var(--success-200), 1);
    }
    .dark .wa-tpl-guide--success {
        --wa-tpl-guide-bg: rgba(var(--success-950), 0.45);
        --wa-tpl-guide-border: rgba(var(--success-500), 0.3);
        --wa-tpl-guide-title: rgba(var(--success-300), 1);
        --wa-tpl-guide-note: rgba(var(--success-300), 1);
        --wa-tpl-guide-icon-bg: rgba(var(--success-800), 0.35);
        --wa-tpl-guide-icon-fg: rgba(var(--success-300), 1);
        --wa-tpl-guide-body: #d1d5db;
        --wa-tpl-guide-rule: rgba(var(--success-500), 0.25);
    }
    .wa-tpl-guide--warning {
        --wa-tpl-guide-bg: rgba(var(--warning-50), 1);
        --wa-tpl-guide-border: rgba(var(--warning-200), 1);
        --wa-tpl-guide-title: rgba(var(--warning-800), 1);
        --wa-tpl-guide-note: rgba(var(--warning-800), 1);
        --wa-tpl-guide-icon-bg: rgba(var(--warning-100), 1);
        --wa-tpl-guide-icon-fg: rgba(var(--warning-700), 1);
        --wa-tpl-guide-body: #374151;
        --wa-tpl-guide-rule: rgba(var(--warning-200), 1);
    }
    .dark .wa-tpl-guide--warning {
        --wa-tpl-guide-bg: rgba(var(--warning-950), 0.45);
        --wa-tpl-guide-border: rgba(var(--warning-500), 0.3);
        --wa-tpl-guide-title: rgba(var(--warning-300), 1);
        --wa-tpl-guide-note: rgba(var(--warning-300), 1);
        --wa-tpl-guide-icon-bg: rgba(var(--warning-800), 0.35);
        --wa-tpl-guide-icon-fg: rgba(var(--warning-300), 1);
        --wa-tpl-guide-body: #d1d5db;
        --wa-tpl-guide-rule: rgba(var(--warning-500), 0.25);
    }
    .wa-tpl-guide--info {
        --wa-tpl-guide-bg: rgba(var(--info-50), 1);
        --wa-tpl-guide-border: rgba(var(--info-200), 1);
        --wa-tpl-guide-title: rgba(var(--info-800), 1);
        --wa-tpl-guide-note: rgba(var(--info-800), 1);
        --wa-tpl-guide-icon-bg: rgba(var(--info-100), 1);
        --wa-tpl-guide-icon-fg: rgba(var(--info-700), 1);
        --wa-tpl-guide-body: #374151;
        --wa-tpl-guide-rule: rgba(var(--info-200), 1);
    }
    .dark .wa-tpl-guide--info {
        --wa-tpl-guide-bg: rgba(var(--info-950), 0.45);
        --wa-tpl-guide-border: rgba(var(--info-500), 0.3);
        --wa-tpl-guide-title: rgba(var(--info-300), 1);
        --wa-tpl-guide-note: rgba(var(--info-300), 1);
        --wa-tpl-guide-icon-bg: rgba(var(--info-800), 0.35);
        --wa-tpl-guide-icon-fg: rgba(var(--info-300), 1);
        --wa-tpl-guide-body: #d1d5db;
        --wa-tpl-guide-rule: rgba(var(--info-500), 0.25);
    }
    .wa-tpl-guide-icon {
        align-items: center;
        background-color: var(--wa-tpl-guide-icon-bg);
        border-radius: 0.625rem;
        color: var(--wa-tpl-guide-icon-fg);
        display: flex;
        flex-shrink: 0;
        height: 2rem;
        justify-content: center;
        width: 2rem;
    }
    .wa-tpl-guide-icon svg {
        height: 1.125rem;
        width: 1.125rem;
    }
    .wa-tpl-guide-content {
        min-width: 0;
    }
    .wa-tpl-guide-title {
        color: var(--wa-tpl-guide-title);
        font-size: 0.875rem;
        font-weight: 600;
        line-height: 1.25rem;
        margin: 0;
    }
    .wa-tpl-guide-list {
        color: var(--wa-tpl-guide-body);
        font-size: 0.8125rem;
        line-height: 1.45;
        list-style: disc;
        margin: 0.5rem 0 0;
        padding-left: 1.125rem;
    }
    .wa-tpl-guide-list li + li {
        margin-top: 0.25rem;
    }
    .wa-tpl-guide-list strong {
        color: var(--wa-tpl-guide-title);
        font-weight: 600;
    }
    .wa-tpl-guide-note {
        align-items: flex-start;
        border-top: 1px solid var(--wa-tpl-guide-rule);
        color: var(--wa-tpl-guide-note);
        display: flex;
        font-size: 0.75rem;
        gap: 0.375rem;
        line-height: 1.45;
        margin-top: 0.625rem;
        padding-top: 0.625rem;
    }
    .wa-tpl-guide-note svg {
        flex-shrink: 0;
        height: 0.875rem;
        margin-top: 0.125rem;
        width: 0.875rem;
    }
    .wa-tpl-guide-note strong {
        font-weight: 600;
    }

    /* Variable basics strip */
    .wa-tpl-varguide {
        background-color: rgba(var(--gray-50), 1);
        border: 1px solid rgba(var(--gray-200), 1);
        border-radius: 0.625rem;
        display: flex;
        gap: 0.625rem;
        padding: 0.75rem 0.875rem;
    }
    .dark .wa-tpl-varguide {
        background-color: rgba(255, 255, 255, 0.03);
        border-color: rgba(255, 255, 255, 0.08);
    }
    .wa-tpl-varguide-icon {
        color: rgba(var(--gray-500), 1);
        flex-shrink: 0;
    }
    .wa-tpl-varguide-icon svg {
        height: 1rem;
        margin-top: 0.125rem;
        width: 1rem;
    }
    .dark .wa-tpl-varguide-icon {
        color: rgba(var(--gray-400), 1);
    }
    .wa-tpl-varguide-content {
        min-width: 0;
    }
    .wa-tpl-varguide-title {
        color: #111827;
        font-size: 0.8125rem;
        font-weight: 600;
        margin: 0;
    }
    .dark .wa-tpl-varguide-title {
        color: #f4f4f5;
    }
    .wa-tpl-varguide-text {
        color: #4b5563;
        font-size: 0.75rem;
        line-height: 1.5;
        margin: 0.25rem 0 0;
    }
    .dark .wa-tpl-varguide-text {
        color: #d1d5db;
    }
    .wa-tpl-code {
        background-color: rgba(var(--gray-200), 1);
        border-radius: 0.25rem;
        color: #1f2937;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 0.6875rem;
        font-weight: 600;
        padding: 0.0625rem 0.3125rem;
    }
    .dark .wa-tpl-code {
        background-color: rgba(255, 255, 255, 0.1);
        color: #e4e4e7;
    }

    /* Body character counter */
    .wa-tpl-counter {
        align-items: center;
        color: #6b7280;
        display: flex;
        flex-wrap: wrap;
        font-size: 0.75rem;
        gap: 0.375rem;
        line-height: 1.25rem;
    }
    .dark .wa-tpl-counter {
        color: #9ca3af;
    }
    .wa-tpl-counter strong {
        color: #374151;
        font-variant-numeric: tabular-nums;
        font-weight: 600;
    }
    .dark .wa-tpl-counter strong {
        color: #e5e7eb;
    }
    .wa-tpl-counter--danger,
    .wa-tpl-counter--danger strong {
        color: rgba(var(--danger-600), 1);
    }
    .dark .wa-tpl-counter--danger,
    .dark .wa-tpl-counter--danger strong {
        color: rgba(var(--danger-400), 1);
    }

    /* Variable mapping rows */
    .wa-tpl-mapping-head {
        display: flex;
        flex-direction: column;
        gap: 0.25rem;
        margin-top: 0.25rem;
    }
    .wa-tpl-mapping-title {
        align-items: center;
        color: #111827;
        display: flex;
        font-size: 0.875rem;
        font-weight: 600;
        gap: 0.375rem;
    }
    .dark .wa-tpl-mapping-title {
        color: #f4f4f5;
    }
    .wa-tpl-mapping-title svg {
        height: 1rem;
        width: 1rem;
    }
    .wa-tpl-mapping-copy {
        color: #6b7280;
        font-size: 0.75rem;
        line-height: 1.5;
        margin: 0;
    }
    .dark .wa-tpl-mapping-copy {
        color: #a1a1aa;
    }
    .wa-tpl-var-row {
        border-top: 1px solid rgba(var(--gray-200), 1);
        padding-top: 0.75rem;
    }
    .dark .wa-tpl-var-row {
        border-top-color: rgba(255, 255, 255, 0.08);
    }
    .wa-tpl-token {
        align-items: center;
        background-color: rgba(var(--primary-50), 1);
        border: 1px solid rgba(var(--primary-200), 1);
        border-radius: 0.5rem;
        color: rgba(var(--primary-700), 1);
        display: inline-flex;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 0.8125rem;
        font-weight: 600;
        height: 2.25rem;
        padding: 0 0.625rem;
    }
    .dark .wa-tpl-token {
        background-color: rgba(var(--primary-950), 1);
        border-color: rgba(var(--primary-500), 0.35);
        color: rgba(var(--primary-300), 1);
    }

    /* Rejection reason callout */
    .wa-tpl-rejection {
        background-color: rgba(var(--danger-50), 1);
        border: 1px solid rgba(var(--danger-200), 1);
        border-radius: 0.75rem;
        display: flex;
        flex-direction: column;
        gap: 0.75rem;
        padding: 1rem;
    }
    .dark .wa-tpl-rejection {
        background-color: rgba(var(--danger-950), 0.4);
        border-color: rgba(var(--danger-500), 0.3);
    }
    .wa-tpl-rejection-head {
        align-items: flex-start;
        display: flex;
        gap: 0.75rem;
    }
    .wa-tpl-rejection-icon {
        align-items: center;
        background-color: rgba(var(--danger-100), 1);
        border-radius: 0.625rem;
        color: rgba(var(--danger-700), 1);
        display: flex;
        flex-shrink: 0;
        height: 2rem;
        justify-content: center;
        width: 2rem;
    }
    .dark .wa-tpl-rejection-icon {
        background-color: rgba(var(--danger-800), 0.4);
        color: rgba(var(--danger-300), 1);
    }
    .wa-tpl-rejection-icon svg {
        height: 1.125rem;
        width: 1.125rem;
    }
    .wa-tpl-rejection-title {
        color: rgba(var(--danger-800), 1);
        font-size: 0.875rem;
        font-weight: 600;
        margin: 0;
    }
    .dark .wa-tpl-rejection-title {
        color: rgba(var(--danger-300), 1);
    }
    .wa-tpl-rejection-reason {
        color: #4b5563;
        font-size: 0.875rem;
        line-height: 1.5;
        margin: 0.25rem 0 0;
        overflow-wrap: anywhere;
        white-space: pre-wrap;
    }
    .dark .wa-tpl-rejection-reason {
        color: #d1d5db;
    }
    .wa-tpl-rejection-steps {
        border-top: 1px solid rgba(var(--danger-200), 1);
        padding-top: 0.625rem;
    }
    .dark .wa-tpl-rejection-steps {
        border-top-color: rgba(var(--danger-500), 0.25);
    }
    .wa-tpl-rejection-steps-title {
        color: #374151;
        font-size: 0.75rem;
        font-weight: 600;
        margin: 0;
    }
    .dark .wa-tpl-rejection-steps-title {
        color: #e5e7eb;
    }
    .wa-tpl-rejection-list {
        color: #4b5563;
        font-size: 0.75rem;
        line-height: 1.5;
        list-style: decimal;
        margin: 0.25rem 0 0;
        padding-left: 1.125rem;
    }
    .dark .wa-tpl-rejection-list {
        color: #d1d5db;
    }
    .wa-tpl-rejection-list li + li {
        margin-top: 0.125rem;
    }
</style>
