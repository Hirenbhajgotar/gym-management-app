<x-filament-panels::page>
    <style>
        @media (min-width: 1024px) {
            .wa-broadcast-layout {
                align-items: start;
            }

            .wa-broadcast-rail {
                position: sticky;
                top: 5rem;
                align-self: start;
                max-height: calc(100vh - 6rem);
                overflow-y: auto;
                padding-right: 0.25rem;
            }
        }
    </style>

    <div class="flex flex-col gap-6">
        @if ($this->lastBroadcast)
            @include('filament.tenant.pages.broadcast-sent-summary', ['broadcast' => $this->lastBroadcast])
        @else
            {{ $this->form }}
        @endif
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
