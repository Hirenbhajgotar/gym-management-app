<x-filament-panels::page>
    <style>
        .wa-broadcast-layout ::selection { background-color: rgba(16, 185, 129, 0.22); }
        .dark .wa-broadcast-layout ::selection { background-color: rgba(52, 211, 153, 0.28); }

        @media (min-width: 1024px) {
            .wa-broadcast-layout {
                align-items: start;
            }

            .wa-broadcast-rail {
                align-self: start;
            }

            /* Always sticky. syncRailStickiness() sets --wa-rail-top so a tall
               rail pins its bottom just inside the viewport instead of
               pinning its top and hiding the send control. */
            .wa-broadcast-rail-sticky {
                position: sticky;
                top: var(--wa-rail-top, 5rem);
            }
        }
    </style>

    <div
        x-data="{}"
        x-init="
            const syncRailStickiness = () => {
                const rail = document.querySelector('.wa-broadcast-rail');
                if (! rail) return;

                rail.style.setProperty('--wa-rail-top', Math.round(Math.min(80, window.innerHeight - rail.offsetHeight - 16)) + 'px');
                rail.classList.add('wa-broadcast-rail-sticky');
            };

            syncRailStickiness();
            window.addEventListener('resize', syncRailStickiness);
            Livewire.hook('commit', ({ succeed }) => succeed(() => requestAnimationFrame(syncRailStickiness)));
        "
        class="flex flex-col gap-6"
    >
        @if ($this->lastBroadcast)
            @include('filament.tenant.pages.broadcast-sent-summary', ['broadcast' => $this->lastBroadcast])
        @elseif ($this->lastSeries)
            @include('filament.tenant.pages.broadcast-sent-summary', [
                'series' => $this->lastSeries,
                'seriesSchedule' => $this->getRecurringScheduleSummary(),
                'seriesRecipients' => $this->targetCount,
            ])
        @else
            {{ $this->form }}
        @endif
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
