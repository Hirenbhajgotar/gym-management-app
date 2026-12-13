<style>
    .wa-series-banner-root {
        background-color: #f8fafc;
        border: 1px solid #cbd5e1;
        border-radius: 0.75rem;
        color: #0f172a;
        padding: 1.5rem;
    }
    .dark .wa-series-banner-root {
        background-color: #111827;
        border-color: #374151;
        color: #f9fafb;
    }

    .wa-series-head {
        align-items: flex-start;
        display: flex;
        justify-content: space-between;
        gap: 1rem;
    }
    .wa-series-ident {
        align-items: flex-start;
        display: flex;
        gap: 0.875rem;
        min-width: 0;
    }
    .wa-series-mark {
        background-color: rgba(var(--primary-100), 1);
        border-radius: 0.75rem;
        color: rgba(var(--primary-700), 1);
        display: grid;
        flex: 0 0 auto;
        height: 2.5rem;
        place-items: center;
        width: 2.5rem;
    }
    .wa-series-mark svg { height: 1.25rem; width: 1.25rem; }
    .dark .wa-series-mark {
        background-color: rgba(var(--primary-700), 0.25);
        color: rgba(var(--primary-300), 1);
    }

    .wa-series-banner-title {
        color: #0f172a;
        font-size: 0.9375rem;
        font-weight: 650;
        letter-spacing: -0.012em;
        line-height: 1.3;
    }
    .wa-series-banner-sub {
        color: #475569;
        font-size: 0.8125rem;
        line-height: 1.5;
        margin-top: 0.25rem;
        max-width: 48ch;
    }
    .dark .wa-series-banner-title { color: #f9fafb; }
    .dark .wa-series-banner-sub { color: #9ca3af; }

    .wa-series-banner-link {
        align-items: center;
        background-color: rgba(var(--primary-600), 1);
        border: 1px solid rgba(var(--primary-600), 1);
        border-radius: 0.625rem;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.12), 0 8px 16px -10px rgba(var(--primary-600), 0.55);
        color: #ffffff;
        display: inline-flex;
        flex: 0 0 auto;
        font-size: 0.8125rem;
        font-weight: 600;
        gap: 0.5rem;
        padding: 0.5rem 0.875rem;
        text-decoration: none;
        transition: background-color 150ms ease, box-shadow 150ms ease, transform 150ms ease;
    }
    .wa-series-banner-link:hover {
        background-color: rgba(var(--primary-700), 1);
        box-shadow: 0 2px 4px rgba(15, 23, 42, 0.14), 0 12px 22px -12px rgba(var(--primary-600), 0.65);
        transform: translateY(-1px);
    }
    .wa-series-banner-link:focus-visible { outline: 2px solid rgba(var(--primary-500), 1); outline-offset: 2px; }
    .dark .wa-series-banner-link { background-color: rgba(var(--primary-600), 1); border-color: rgba(var(--primary-600), 1); }
    .dark .wa-series-banner-link:hover { background-color: rgba(var(--primary-500), 1); border-color: rgba(var(--primary-500), 1); }
    .dark .wa-series-banner-link:focus-visible { outline-color: rgba(var(--primary-400), 1); }

    .wa-series-list {
        border-top: 1px solid #e2e8f0;
        display: flex;
        flex-direction: column;
        gap: 0.375rem;
        margin-top: 1.25rem;
        padding-top: 0.75rem;
    }
    .dark .wa-series-list { border-top-color: #374151; }

    .wa-series-item {
        align-items: center;
        border: 1px solid transparent;
        border-radius: 0.625rem;
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem 0.75rem;
        padding: 0.625rem 0.75rem;
        transition: background-color 150ms ease, border-color 150ms ease;
    }
    .wa-series-item:hover { background-color: #f1f5f9; border-color: #e2e8f0; }
    .dark .wa-series-item:hover { background-color: #1f2937; border-color: #374151; }

    .wa-series-name {
        align-items: center;
        color: #0f172a;
        display: inline-flex;
        font-size: 0.875rem;
        font-weight: 600;
        gap: 0.5rem;
        letter-spacing: -0.01em;
        min-width: 0;
    }
    .dark .wa-series-name { color: #f9fafb; }
    .wa-series-live {
        background-color: rgba(var(--success-500), 1);
        border-radius: 9999px;
        box-shadow: 0 0 0 3px rgba(var(--success-500), 0.15);
        flex: 0 0 auto;
        height: 0.5rem;
        width: 0.5rem;
    }

    .wa-series-chip {
        align-items: center;
        background-color: #f1f5f9;
        border-radius: 9999px;
        color: #475569;
        display: inline-flex;
        font-size: 0.75rem;
        font-weight: 500;
        gap: 0.375rem;
        line-height: 1.4;
        padding: 0.1875rem 0.5rem;
        white-space: nowrap;
    }
    .dark .wa-series-chip { background-color: #1f2937; color: #cbd5e1; }

    .wa-series-next {
        align-items: center;
        color: #64748b;
        display: inline-flex;
        gap: 0.4375rem;
        margin-left: auto;
        padding-left: 0.25rem;
    }
    .wa-series-next svg { flex: 0 0 auto; }
    .wa-series-next-label { font-size: 0.6875rem; }
    .wa-series-next-date {
        color: rgba(var(--primary-700), 1);
        font-size: 0.8125rem;
        font-weight: 600;
        white-space: nowrap;
    }
    .dark .wa-series-next { color: #9ca3af; }
    .dark .wa-series-next-date { color: rgba(var(--primary-300), 1); }
</style>

<div class="wa-series-banner-root">
    <div class="wa-series-head">
        <div class="wa-series-ident">
            <span class="wa-series-mark" aria-hidden="true">
                <x-heroicon-o-arrow-path class="w-4 h-4" />
            </span>
            <div>
                <p class="wa-series-banner-title">Active broadcast series</p>
                <p class="wa-series-banner-sub">
                    These recurring campaigns keep their original audience and template.
                </p>
            </div>
        </div>
        <a
            href="{{ $seriesUrl }}"
            target="_blank"
            rel="noopener noreferrer"
            onclick="window.open(this.href, '_blank'); return false;"
            class="wa-series-banner-link"
        >
            Manage broadcast series
            <x-heroicon-o-arrow-top-right-on-square class="w-4 h-4" />
        </a>
    </div>

    <div class="wa-series-list">
        @foreach ($series as $item)
            @php
                $times = collect($item->clock_times ?? [])
                    ->filter(fn ($time): bool => is_string($time))
                    ->map(fn (string $time): string => \Illuminate\Support\Carbon::parse($time)->format('g:i A'))
                    ->implode(', ');
            @endphp
            <div class="wa-series-item">
                <span class="wa-series-name">
                    <span class="wa-series-live" aria-hidden="true"></span>
                    {{ $item->template_display_name }}
                </span>
                <span class="wa-series-chip">{{ $item->cadence->getLabel() }}</span>
                @if ($times !== '')
                    <span class="wa-series-chip">{{ $times }}</span>
                @endif
                @if ($item->next_run_at)
                    <span class="wa-series-next">
                        <x-heroicon-o-calendar-days class="w-4 h-4" />
                        <span class="wa-series-next-label">Next run</span>
                        <span class="wa-series-next-date">
                            {{ $item->next_run_at->format('M d, Y g:i A') }}
                        </span>
                    </span>
                @endif
            </div>
        @endforeach
    </div>
</div>
