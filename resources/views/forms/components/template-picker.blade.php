@php
    $statePath = $getStatePath();
    $name = $getName();
    $hasError = $errors->has($statePath) || $errors->has($name) || $errors->has("data.{$name}") || $errors->has("data.{$statePath}");
    $selectedId = (string) ($getState() ?? '');

    $cards = $getCards();
    $searchTexts = collect($cards)->pluck('search_text')->all();
@endphp

{{-- Filament pages do not load the app's Vite CSS, so the picker accents live
    here instead of relying on palette values that never reach the browser. --}}
<style>
    .tpl-search { border-color: #d1d5db; }
    .dark .tpl-search { border-color: rgba(255, 255, 255, 0.1); }
    .tpl-search:focus { border-color: #f59e0b; outline: none; box-shadow: 0 0 0 2px rgba(245, 158, 11, 0.25); }
    .dark .tpl-search:hover { border-color: #fbbf24; }
    .dark .tpl-search:focus { border-color: #f59e0b; }

    .tpl-card { border-color: #e5e7eb; background-color: #fff; position: relative; }
    .dark .tpl-card { border-color: rgba(255, 255, 255, 0.1); background-color: #18181b; }
    .tpl-card:hover { border-color: #34d399; }
    .tpl-card-selected { border-color: #10b981; background-color: #ecfdf5; }
    .dark .tpl-card-selected { border-color: #34d399; background-color: rgba(6, 95, 70, 0.3); }
    .tpl-card-error { border-color: #f87171; background-color: rgba(254, 242, 242, 0.6); }
    .dark .tpl-card-error { border-color: #f87171; background-color: rgba(127, 29, 29, 0.3); }

    .tpl-card-busy { pointer-events: none; }
    .tpl-card-busy .tpl-card-title,
    .tpl-card-busy .tpl-card-body { opacity: 0.45; }

    .tpl-card-loading {
        position: absolute;
        inset: 0;
        border-radius: inherit;
        background-color: rgba(255, 255, 255, 0.78);
    }
    .dark .tpl-card-loading { background-color: rgba(24, 24, 27, 0.82); }

    .tpl-spin { animation: tpl-spin 0.8s linear infinite; }
    @keyframes tpl-spin { to { transform: rotate(360deg); } }

    .tpl-accent { color: #047857; }
    .dark .tpl-accent { color: #6ee7b7; }
    .tpl-badge-selected { background-color: #059669; color: #fff; }
    .dark .tpl-badge-selected { background-color: #10b981; color: #fff; }
    .tpl-badge-select { border: 1px solid #059669; color: #047857; }
    .dark .tpl-badge-select { border-color: #34d399; color: #6ee7b7; }
    .tpl-card:hover .tpl-badge-select { background-color: #ecfdf5; }
    .dark .tpl-card:hover .tpl-badge-select { background-color: rgba(6, 95, 70, 0.3); }

    .tpl-badge { background-color: #f3f4f6; color: #1f2937; }
    .dark .tpl-badge { background-color: #374151; color: #e5e7eb; }
    .tpl-badge-info { background-color: #e0f2fe; color: #075985; }
    .dark .tpl-badge-info { background-color: rgba(14, 165, 233, 0.2); color: #bae6fd; }
    .tpl-badge-success { background-color: #d1fae5; color: #065f46; }
    .dark .tpl-badge-success { background-color: rgba(16, 185, 129, 0.2); color: #a7f3d0; }
    .tpl-badge-warning { background-color: #fef3c7; color: #92400e; }
    .dark .tpl-badge-warning { background-color: rgba(245, 158, 11, 0.2); color: #fde68a; }
    .tpl-badge-danger { background-color: #fee2e2; color: #991b1b; }
    .dark .tpl-badge-danger { background-color: rgba(239, 68, 68, 0.2); color: #fecaca; }

    .tpl-card-body { border-color: rgba(0, 0, 0, 0.08); background-color: rgba(255, 255, 255, 0.8); color: #374151; }
    .dark .tpl-card-body { border-color: rgba(255, 255, 255, 0.1); background-color: rgba(24, 24, 27, 0.7); color: #e5e7eb; }

    .tpl-applying { color: #047857; }
    .dark .tpl-applying { color: #6ee7b7; }

    /* Keep the search bar visible while the template list scrolls. */
    .wa-template-grid {
        max-height: 30rem;
        overflow-y: auto;
        padding-right: 0.25rem;
        scrollbar-width: thin;
        scrollbar-color: rgba(16, 185, 129, 0.35) transparent;
    }
    .wa-template-grid::-webkit-scrollbar { width: 6px; }
    .wa-template-grid::-webkit-scrollbar-track { background: transparent; }
    .wa-template-grid::-webkit-scrollbar-thumb { background: rgba(16, 185, 129, 0.35); border-radius: 999px; }
    .dark .wa-template-grid { scrollbar-color: rgba(52, 211, 153, 0.4) transparent; }
    .dark .wa-template-grid::-webkit-scrollbar-thumb { background: rgba(52, 211, 153, 0.4); }
</style>

<x-dynamic-component
    :component="$getFieldWrapperView()"
    :field="$field"
    class="w-full min-w-0"
>
    <div
        x-data="{
            search: '',
            searchTexts: @js($searchTexts),
            matches(text) {
                const term = this.search.trim().toLowerCase();

                return term === '' || text.toLowerCase().includes(term);
            },
            get visibleCount() {
                return this.searchTexts.filter((text) => this.matches(text)).length;
            },
        }"
        class="w-full min-w-0"
    >
        <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <label class="sr-only" for="template-search-{{ $name }}">Search templates</label>
            <input
                id="template-search-{{ $name }}"
                type="search"
                x-model="search"
                placeholder="Search templates"
                autocomplete="off"
                class="tpl-search block w-full rounded-lg border bg-white px-3 py-2 text-sm text-gray-900 placeholder:text-gray-500 focus:outline-none dark:bg-gray-900 dark:text-white dark:placeholder:text-gray-400"
            />

            <p
                class="text-xs text-gray-600 dark:text-gray-300"
                wire:loading.remove
                wire:target="selectTemplate"
            >
                {{ count($cards) }} {{ count($cards) === 1 ? 'template' : 'templates' }} available
            </p>

            <p
                class="tpl-applying inline-flex items-center gap-2 text-xs font-semibold"
                wire:loading
                wire:target="selectTemplate"
                role="status"
            >
                <svg class="tpl-spin h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4z"></path>
                </svg>
                Applying template…
            </p>
        </div>

        <div class="wa-template-grid grid grid-cols-1 gap-4 md:grid-cols-2">
            @foreach ($cards as $card)
                @php
                    $isSelected = $selectedId !== '' && $selectedId === $card['id'];
                    $variableCount = $card['variable_count'];
                    $badgeTone = match (true) {
                        str_contains($card['badge_classes'], 'sky') => 'info',
                        str_contains($card['badge_classes'], 'emerald') => 'success',
                        str_contains($card['badge_classes'], 'amber') => 'warning',
                        str_contains($card['badge_classes'], 'red') => 'danger',
                        default => 'neutral',
                    };
                @endphp

                <div
                    x-show="matches(@js($card['search_text']))"
                    x-cloak
                    class="min-w-0"
                >
                    <button
                        type="button"
                        aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                        wire:click="selectTemplate({{ $card['id'] }})"
                        wire:target="selectTemplate({{ $card['id'] }})"
                        wire:loading.class="tpl-card-busy"
                        class="tpl-card group flex h-full w-full min-w-0 flex-col gap-3 rounded-xl border p-4 text-left shadow-2xs transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 {{ $isSelected ? 'tpl-card-selected' : ($hasError ? 'tpl-card-error' : '') }}"
                    >
                        <div class="flex w-full items-center justify-between gap-2">
                            @if ($card['badge'] !== '')
                                <span class="tpl-badge tpl-badge-{{ $badgeTone }} inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold uppercase tracking-wider">
                                    {{ $card['badge'] }}
                                </span>
                            @else
                                <span></span>
                            @endif

                            @if ($isSelected)
                                <span class="tpl-accent flex shrink-0 items-center gap-1 text-xs font-bold">
                                    <x-filament::icon icon="heroicon-s-check-circle" class="h-5 w-5" aria-hidden="true" />
                                </span>
                            @endif
                        </div>

                        <h4 class="tpl-card-title w-full min-w-0 truncate text-base font-bold tracking-tight text-gray-900 dark:text-white">
                            {{ $card['title'] }}
                        </h4>

                        @if ($card['body'] !== '')
                            <p class="tpl-card-body w-full min-w-0 break-words rounded-lg border p-3 text-xs leading-relaxed">
                                {{ $card['body'] }}
                            </p>
                        @endif

                        <div class="mt-auto flex w-full items-center justify-between gap-2">
                            <span class="text-xs font-medium text-gray-600 dark:text-gray-300">
                                {{ $variableCount }} {{ $variableCount === 1 ? 'variable' : 'variables' }}
                            </span>

                            @if ($isSelected)
                                <span class="tpl-badge-selected rounded-lg px-3 py-1.5 text-xs font-extrabold text-white">Selected</span>
                            @else
                                <span class="tpl-badge-select rounded-lg px-3 py-1.5 text-xs font-bold transition">Select</span>
                            @endif
                        </div>

                        <span
                            class="tpl-card-loading z-10 flex items-center justify-center"
                            wire:loading
                            wire:target="selectTemplate({{ $card['id'] }})"
                            role="status"
                        >
                            <svg class="tpl-spin h-6 w-6" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="#059669" stroke-width="3"></circle>
                                <path class="opacity-90" fill="#059669" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4z"></path>
                            </svg>
                            <span class="sr-only">Applying template…</span>
                        </span>
                    </button>
                </div>
            @endforeach
        </div>

        @if ($cards !== [])
            <div
                x-show="visibleCount === 0"
                x-cloak
                class="mt-3 rounded-xl border border-dashed border-gray-300 bg-white px-6 py-8 text-center dark:border-white/10 dark:bg-gray-900"
            >
                <x-filament::icon icon="heroicon-o-magnifying-glass" class="mx-auto h-6 w-6 text-gray-500 dark:text-gray-400" aria-hidden="true" />
                <p class="mt-2 text-sm font-medium text-gray-700 dark:text-gray-200">No templates match your search</p>
                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Try another name, category or snippet.</p>
            </div>
        @endif
    </div>
</x-dynamic-component>
