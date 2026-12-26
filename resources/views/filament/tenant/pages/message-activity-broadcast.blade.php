<x-filament-panels::page>
    <div>
        <x-filament::link :href="$backUrl" icon="heroicon-o-arrow-left">
            Back to Message Activity
        </x-filament::link>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
