<x-filament-panels::page>
    @if ($backUrl !== '')
        <div>
            <x-filament::link :href="$backUrl" icon="heroicon-o-arrow-left">
                Back to Message Activity
            </x-filament::link>
        </div>
    @endif

    {{ $this->table }}
</x-filament-panels::page>
