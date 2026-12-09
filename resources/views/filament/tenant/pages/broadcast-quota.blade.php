@php
    $statusClasses = $remaining > 0
        ? 'text-emerald-600 dark:text-emerald-400'
        : 'text-red-600 dark:text-red-400';
@endphp

<div class="flex items-center gap-4">
    <div class="flex items-center gap-2">
        <span class="text-sm text-gray-600 dark:text-gray-400">Today's quota:</span>
        <span class="font-bold {{ $statusClasses }}">{{ $remaining }}/{{ $limit }} remaining</span>
    </div>
</div>

@if ($minutesLeft !== null)
    <div class="mt-1 flex items-center gap-1 text-xs text-amber-600 dark:text-amber-400">
        <x-filament::icon icon="heroicon-o-clock" class="h-3.5 w-3.5 shrink-0" />
        <span>Next broadcast available in {{ $minutesLeft }} minute(s)</span>
    </div>
@endif
