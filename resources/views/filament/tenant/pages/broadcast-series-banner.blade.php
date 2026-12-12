@php
    $cadenceLabels = \App\Models\BroadcastSeries::cadenceOptions();
@endphp

<style>
    .wa-series-banner-root {
        background-color: #f8fafc;
        border-color: #cbd5e1;
        color: #0f172a;
    }
    .wa-series-banner-title { color: #0f172a; }
    .wa-series-banner-sub,
    .wa-series-banner-detail { color: #475569; }
    .wa-series-banner-name { color: #0f172a; }
    .wa-series-banner-link {
        background-color: #0f766e;
        border-color: #0f766e;
        color: #ffffff;
        padding: 0.5rem 1rem;
    }
    .dark .wa-series-banner-root {
        background-color: #111827;
        border-color: #374151;
        color: #f9fafb;
    }
    .dark .wa-series-banner-title,
    .dark .wa-series-banner-name { color: #f9fafb; }
    .dark .wa-series-banner-sub,
    .dark .wa-series-banner-detail { color: #9ca3af; }
    .dark .wa-series-banner-link {
        background-color: #0d9488;
        border-color: #0d9488;
        color: #ffffff;
    }
</style>

<div class="wa-series-banner-root rounded-lg border px-6 py-8">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="wa-series-banner-title font-semibold text-sm">Active broadcast series</p>
            <p class="wa-series-banner-sub text-xs mt-2">
                These recurring campaigns keep their original audience and template.
            </p>
        </div>
        <a
            href="{{ $seriesUrl }}"
            target="_blank"
            rel="noopener noreferrer"
            onclick="window.open(this.href, '_blank'); return false;"
            class="wa-series-banner-link inline-flex items-center gap-2 rounded-lg border text-sm font-semibold"
        >
            Manage broadcast series
            <x-heroicon-o-arrow-top-right-on-square class="w-4 h-4" />
        </a>
    </div>

    @foreach ($series as $item)
        @php
            $times = collect($item->clock_times ?? [])
                ->filter(fn ($time): bool => is_string($time))
                ->map(fn (string $time): string => \Illuminate\Support\Carbon::parse($time)->format('g:i A'))
                ->implode(', ');
        @endphp
        <div class="flex flex-wrap items-center gap-4 mt-2 border-t border-gray-200 dark:border-gray-700 pt-2">
            <span class="wa-series-banner-name text-sm font-semibold">{{ $item->template_display_name }}</span>
            <span class="wa-series-banner-detail text-xs">{{ $cadenceLabels[$item->cadence] ?? ucfirst($item->cadence) }}</span>
            @if ($times !== '')
                <span class="wa-series-banner-detail text-xs">{{ $times }}</span>
            @endif
            @if ($item->next_run_at)
                <span class="wa-series-banner-detail text-xs">
                    Next run {{ $item->next_run_at->format('M d, Y g:i A') }}
                </span>
            @endif
        </div>
    @endforeach
</div>
