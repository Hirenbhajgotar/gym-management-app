@php
    $excludedMembers = $this->getExcludedMembers();
@endphp

<div class="flex flex-col gap-4">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-2">
            <x-filament::icon
                icon="heroicon-o-user-group"
                class="h-5 w-5 shrink-0 text-primary-600 dark:text-primary-400"
            />
            <span class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                Total recipients: {{ number_format($this->targetCount) }}
            </span>
        </div>

        @if ($this->targetCount > 0)
            <span class="text-xs text-gray-500 dark:text-gray-400">
                Search the list, or remove someone without changing the audience.
            </span>
        @endif
    </div>

    @if ($this->targetCount > 0)
        <div class="w-full overflow-x-auto">
            {{ $this->table }}
        </div>
    @else
        <div class="rounded-xl border border-dashed border-gray-300 bg-white px-6 py-8 text-center dark:border-white/10 dark:bg-gray-900">
            <x-filament::icon
                icon="heroicon-o-user-group"
                class="mx-auto h-6 w-6 text-gray-500 dark:text-gray-400"
                aria-hidden="true"
            />
            <p class="mt-2 text-sm font-medium text-gray-700 dark:text-gray-200">
                No recipients yet
            </p>
            <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">
                Apply filters or select members to see recipients.
            </p>
        </div>
    @endif

    <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
        <div class="flex items-center gap-2">
            <x-filament::icon
                icon="heroicon-o-no-symbol"
                class="h-5 w-5 shrink-0 text-danger-600 dark:text-danger-400"
            />
            <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-100">
                Excluded ({{ $excludedMembers->count() }})
            </h3>
        </div>

        @if ($excludedMembers->isNotEmpty())
            <ul class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                @foreach ($excludedMembers as $member)
                    <li class="flex flex-col gap-2 rounded-lg border border-gray-200 bg-white px-3 py-2 dark:border-white/10 dark:bg-gray-900 sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-sm text-gray-700 dark:text-gray-200">{{ $member->name }}</span>

                        <button
                            type="button"
                            wire:click="restoreMember({{ $member->id }})"
                            wire:loading.attr="disabled,aria-busy"
                            wire:target="restoreMember({{ $member->id }})"
                            class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-sm font-medium text-primary-600 hover:bg-primary-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:cursor-wait disabled:opacity-60 dark:text-primary-400 dark:hover:bg-primary-500/10 dark:focus-visible:ring-primary-400"
                        >
                            <span wire:loading.remove wire:target="restoreMember({{ $member->id }})" class="inline-flex items-center gap-1">
                                <x-filament::icon
                                    icon="heroicon-o-arrow-uturn-left"
                                    class="h-4 w-4"
                                    aria-hidden="true"
                                />
                                Restore
                            </span>

                            <span wire:loading wire:target="restoreMember({{ $member->id }})" class="inline-flex items-center gap-1">
                                <x-filament::loading-indicator class="h-4 w-4" />
                                Restoring...
                            </span>
                        </button>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">
                {{ $this->targetCount > 0 ? 'No recipients are excluded. Use Remove on a row to exclude someone.' : 'Excluded recipients will appear here.' }}
            </p>
        @endif
    </div>
</div>
