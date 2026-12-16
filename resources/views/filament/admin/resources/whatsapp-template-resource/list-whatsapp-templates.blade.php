<x-filament-panels::page
    @class([
        'fi-resource-list-records-page',
        'fi-resource-' . str_replace('/', '-', $this->getResource()::getSlug()),
    ])
>
    <style>
        .wa-draft-approval-banner {
            --wa-draft-banner-bg: rgba(var(--warning-50), 1);
            --wa-draft-banner-border: rgba(var(--warning-200), 1);
            --wa-draft-banner-fg: rgba(var(--warning-900), 1);
            --wa-draft-banner-icon-bg: rgba(var(--warning-100), 1);
            --wa-draft-banner-icon-fg: rgba(var(--warning-800), 1);
            background-color: var(--wa-draft-banner-bg);
            border: 1px solid var(--wa-draft-banner-border);
        }
        .dark .wa-draft-approval-banner {
            --wa-draft-banner-bg: rgba(var(--warning-950), 0.4);
            --wa-draft-banner-border: rgba(var(--warning-500), 0.3);
            --wa-draft-banner-fg: rgba(var(--warning-300), 1);
            --wa-draft-banner-icon-bg: rgba(var(--warning-800), 0.4);
            --wa-draft-banner-icon-fg: rgba(var(--warning-300), 1);
        }
        .wa-draft-approval-banner-inner {
            align-items: flex-start;
            display: flex;
            gap: 1rem;
        }
        .wa-draft-approval-banner-icon {
            align-items: center;
            background-color: var(--wa-draft-banner-icon-bg);
            border-radius: 0.75rem;
            color: var(--wa-draft-banner-icon-fg);
            display: flex;
            flex-shrink: 0;
            height: 2.5rem;
            justify-content: center;
            width: 2.5rem;
        }
        .wa-draft-approval-banner-title {
            color: var(--wa-draft-banner-fg);
            font-weight: 600;
        }
        .wa-draft-approval-banner-body {
            color: #4b5563;
            font-size: 0.875rem;
            margin-top: 0.25rem;
        }
        .dark .wa-draft-approval-banner-body {
            color: #d1d5db;
        }
    </style>

    <div class="flex flex-col gap-y-6">
        <x-filament-panels::resources.tabs />

        @php
            $draftTemplateCount = $this->getDraftTemplateCount();
        @endphp

        @if ($draftTemplateCount > 0)
            <x-filament::section class="wa-draft-approval-banner">
                <div class="wa-draft-approval-banner-inner">
                    <span class="wa-draft-approval-banner-icon" aria-hidden="true">
                        <x-heroicon-o-clock class="h-5 w-5" />
                    </span>
                    <div>
                        <p class="wa-draft-approval-banner-title">
                            {{ $draftTemplateCount }} {{ \Illuminate\Support\Str::plural('draft template', $draftTemplateCount) }} {{ $draftTemplateCount === 1 ? 'needs' : 'need' }} Meta approval
                        </p>
                        <p class="wa-draft-approval-banner-body">
                            Submit your draft templates to Meta for approval — only approved templates can be used in broadcasts and automated notifications.
                        </p>
                    </div>
                </div>
            </x-filament::section>
        @endif

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE, scopes: $this->getRenderHookScopes()) }}

        {{ $this->table }}

        {{ \Filament\Support\Facades\FilamentView::renderHook(\Filament\View\PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER, scopes: $this->getRenderHookScopes()) }}
    </div>
</x-filament-panels::page>
