@php
    use App\Enums\TemplateCategoryEnum;
    use Illuminate\Support\Str;

    $statePath = $getStatePath();
    $name = $getName();
    $hasError = $errors->has($statePath) || $errors->has($name) || $errors->has("data.{$name}") || $errors->has("data.{$statePath}");
    $selectedId = (string) ($getState() ?? '');

    $cards = collect($getTemplates())->map(function ($template) {
        $extract = static function (string $key, mixed $default = '') use ($template): mixed {
            if (is_array($template)) {
                return $template[$key] ?? $default;
            }

            if ($template instanceof \ArrayAccess && isset($template[$key])) {
                return $template[$key];
            }

            return $default;
        };

        $id = (string) ($extract('id') ?? '');
        $title = (string) ($extract('display_name') ?: $extract('name') ?: 'Template');
        $body = (string) ($extract('body') ?: $extract('content') ?: '');
        $category = $extract('category');

        $badgeText = (string) ($extract('badge') ?? '');
        $colorName = 'gray';
        if ($category instanceof TemplateCategoryEnum) {
            $badgeText = $category->getLabel();
            $colorName = $category->getColor();
        } elseif (is_string($category) && $category !== '') {
            $case = TemplateCategoryEnum::tryFrom(strtolower($category));
            if ($case !== null) {
                $badgeText = $case->getLabel();
                $colorName = $case->getColor();
            } elseif ($badgeText === '') {
                $badgeText = ucfirst($category);
            }
        }

        $badgeClasses = match ($colorName) {
            'success' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/70 dark:text-emerald-200',
            'warning' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/70 dark:text-amber-200',
            'info' => 'bg-sky-100 text-sky-800 dark:bg-sky-900/70 dark:text-sky-200',
            'danger' => 'bg-red-100 text-red-800 dark:bg-red-900/70 dark:text-red-200',
            default => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-100',
        };

        $placeholders = $extract('variable_placeholder', []);
        $variableCount = $extract('variable_count');
        if (blank($variableCount)) {
            $variableCount = is_array($placeholders) ? count($placeholders) : 0;
        }

        return [
            'id' => $id,
            'title' => $title,
            'body' => Str::limit($body, 140),
            'badge' => $badgeText,
            'badge_classes' => $badgeClasses,
            'variable_count' => (int) $variableCount,
            'search_text' => Str::lower("{$title} {$body} {$badgeText}"),
        ];
    })->all();

    $searchTexts = collect($cards)->pluck('search_text')->all();
@endphp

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
                class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 placeholder:text-gray-500 hover:border-emerald-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/40 dark:border-gray-600 dark:bg-gray-900 dark:text-white dark:placeholder:text-gray-400 dark:hover:border-emerald-500 dark:focus:border-emerald-400"
            />

            <p class="text-xs text-gray-600 dark:text-gray-300">
                {{ count($cards) }} {{ count($cards) === 1 ? 'template' : 'templates' }} available
            </p>
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            @foreach ($cards as $card)
                @php
                    $isSelected = $selectedId !== '' && $selectedId === $card['id'];
                    $variableCount = $card['variable_count'];
                @endphp

                <div
                    x-show="matches(@js($card['search_text']))"
                    x-cloak
                    class="min-w-0"
                >
                    <button
                        type="button"
                        aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                        @click="$wire.set('{{ $statePath }}', @js($card['id']))"
                        class="group flex h-full w-full min-w-0 flex-col gap-3 rounded-xl border p-4 text-left shadow-2xs transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 dark:focus-visible:ring-emerald-400 dark:focus-visible:ring-offset-gray-900 {{ $isSelected ? 'border-emerald-500 bg-emerald-50 dark:border-emerald-400 dark:bg-emerald-950/60' : ($hasError ? 'border-red-400 bg-red-50/60 dark:border-red-500 dark:bg-red-950/30' : 'border-gray-200 bg-white hover:border-emerald-400 dark:border-gray-700 dark:bg-gray-900 dark:hover:border-emerald-500') }}"
                    >
                        <div class="flex w-full items-center justify-between gap-2">
                            @if ($card['badge'] !== '')
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold uppercase tracking-wider {{ $card['badge_classes'] }}">
                                    {{ $card['badge'] }}
                                </span>
                            @else
                                <span></span>
                            @endif

                            @if ($isSelected)
                                <span class="flex shrink-0 items-center gap-1 text-xs font-bold text-emerald-700 dark:text-emerald-300">
                                    <x-filament::icon icon="heroicon-s-check-circle" class="h-5 w-5" aria-hidden="true" />
                                </span>
                            @endif
                        </div>

                        <h4 class="w-full min-w-0 truncate text-base font-bold tracking-tight text-gray-900 dark:text-white">
                            {{ $card['title'] }}
                        </h4>

                        @if ($card['body'] !== '')
                            <p class="w-full min-w-0 break-words rounded-lg border border-gray-200/80 bg-white/80 p-3 text-xs leading-relaxed text-gray-700 dark:border-gray-700/60 dark:bg-gray-900/70 dark:text-gray-200">
                                {{ $card['body'] }}
                            </p>
                        @endif

                        <div class="mt-auto flex w-full items-center justify-between gap-2">
                            <span class="text-xs font-medium text-gray-600 dark:text-gray-300">
                                {{ $variableCount }} {{ $variableCount === 1 ? 'variable' : 'variables' }}
                            </span>

                            @if ($isSelected)
                                <span class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-extrabold text-white dark:bg-emerald-500">Selected</span>
                            @else
                                <span class="rounded-lg border border-emerald-600 px-3 py-1.5 text-xs font-bold text-emerald-700 transition group-hover:bg-emerald-50 dark:border-emerald-400 dark:text-emerald-300 dark:group-hover:bg-emerald-950/60">Select</span>
                            @endif
                        </div>
                    </button>
                </div>
            @endforeach
        </div>

        @if ($cards !== [])
            <div
                x-show="visibleCount === 0"
                x-cloak
                class="rounded-xl border border-dashed border-gray-300 bg-gray-50 p-8 text-center dark:border-gray-600 dark:bg-gray-900/60"
            >
                <x-filament::icon icon="heroicon-o-magnifying-glass" class="mx-auto h-6 w-6 text-gray-500 dark:text-gray-400" aria-hidden="true" />
                <p class="mt-2 text-sm font-medium text-gray-700 dark:text-gray-200">No templates match your search</p>
                <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">Try another name, category or snippet.</p>
            </div>
        @endif
    </div>
</x-dynamic-component>
