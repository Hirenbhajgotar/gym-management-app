<?php

declare(strict_types=1);

namespace App\Forms\Components;

use App\Enums\TemplateCategoryEnum;
use App\Support\TemplateVariableMap;
use ArrayAccess;
use Closure;
use Filament\Forms\Components\Field;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * TemplatePicker
 *
 * A custom Filament field component for selecting a WhatsApp template
 * from a list of template models/arrays inside a searchable responsive grid.
 * Operates as a single Field instance named 'template_id' to prevent duplicate field wrapper error messages.
 */
class TemplatePicker extends Field
{
    protected string $view = 'forms.components.template-picker';

    /** @var array<int|string, mixed>|Collection<*, *>|Closure */
    protected array|Collection|Closure $templates = [];

    protected bool|Closure $isSearchable = false;

    protected string|Closure|null $manageUrl = null;

    protected string|Closure|null $manageLabel = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hiddenLabel();
    }

    /**
     * Set the list of template models, collections, or arrays.
     *
     * @param  array<int|string, mixed>|Collection<*, *>|Closure  $templates
     */
    public function templates(array|Collection|Closure $templates): static
    {
        $this->templates = $templates;

        return $this;
    }

    /**
     * Alias for templates().
     *
     * @param  array<int|string, mixed>|Collection<*, *>|Closure  $options
     */
    public function options(array|Collection|Closure $options): static
    {
        return $this->templates($options);
    }

    /**
     * Enable search functionality.
     */
    public function searchable(bool|Closure $condition = true): static
    {
        $this->isSearchable = $condition;

        return $this;
    }

    /**
     * Check if picker is searchable.
     */
    public function isSearchable(): bool
    {
        return (bool) $this->evaluate($this->isSearchable);
    }

    /**
     * Set quick management link URL (e.g., "+ Create Template").
     */
    public function manageUrl(string|Closure|null $url, string|Closure|null $label = 'Manage Templates'): static
    {
        $this->manageUrl = $url;
        if ($label !== null) {
            $this->manageLabel = $label;
        }

        return $this;
    }

    /**
     * Get manage URL.
     */
    public function getManageUrl(): ?string
    {
        $url = $this->evaluate($this->manageUrl);

        return is_string($url) && filled($url) ? $url : null;
    }

    /**
     * Get manage label.
     */
    public function getManageLabel(): ?string
    {
        $label = $this->evaluate($this->manageLabel);

        return is_string($label) && filled($label) ? $label : null;
    }

    /**
     * Get the resolved templates array.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTemplates(): array
    {
        $evaluated = $this->evaluate($this->templates);

        if ($evaluated instanceof Collection) {
            $evaluated = $evaluated->toArray();
        }

        /** @var array<int|string, mixed> $items */
        $items = is_array($evaluated) ? $evaluated : [];

        /** @var array<int, array<string, mixed>> $result */
        $result = array_values(array_map(function ($item) {
            if (is_array($item)) {
                $id = $item['id'] ?? '';
                $title = $item['title'] ?? $item['display_name'] ?? $item['name'] ?? '';
                $body = $item['body'] ?? $item['content'] ?? '';
                $badge = $item['badge'] ?? $item['category'] ?? '';

                return array_merge([
                    'id' => is_scalar($id) ? (string) $id : '',
                    'title' => is_scalar($title) ? (string) $title : '',
                    'body' => is_scalar($body) ? (string) $body : '',
                    'badge' => is_scalar($badge) ? (string) $badge : '',
                ], $item);
            }

            return $item;
        }, $items));

        return $result;
    }

    /**
     * Normalise the resolved templates into the card view models rendered by
     * the picker (title, body snippet, category badge, variable count and
     * lower-cased search text).
     *
     * @return array<int, array{
     *     id: string,
     *     title: string,
     *     body: string,
     *     badge: string,
     *     badge_classes: string,
     *     variable_count: int,
     *     search_text: string
     * }>
     */
    public function getCards(): array
    {
        $cards = array_map(function (mixed $template): array {
            $extract = static function (string $key, mixed $default = '') use ($template): mixed {
                if (is_array($template)) {
                    return $template[$key] ?? $default;
                }

                if ($template instanceof ArrayAccess && isset($template[$key])) {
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

            $placeholders = TemplateVariableMap::body($extract('variable_placeholder', []));
            $variableCount = $extract('variable_count');

            if (blank($variableCount)) {
                $variableCount = count($placeholders);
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
        }, $this->getTemplates());

        return array_values($cards);
    }
}
