<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources;

use App\Actions\WhatsAppTemplate\DeleteTemplateAction;
use App\Actions\WhatsAppTemplate\SubmitDraftTemplatesAction;
use App\Actions\WhatsAppTemplate\SubmitTemplateAction;
use App\Enums\DefaultRole;
use App\Enums\TemplateCategoryEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\CreateWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\EditWhatsAppTemplate;
use App\Filament\Admin\Resources\WhatsAppTemplateResource\Pages\ListWhatsAppTemplates;
use App\Filament\BaseResources\BaseResource;
use App\Filament\Components\WhatsAppTemplateBodySchema;
use App\Filament\Components\WhatsAppTemplateFooterSchema;
use App\Filament\Components\WhatsAppTemplateHeaderSchema;
use App\Interfaces\TemplateManagementInterface;
use App\Models\Gym;
use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use App\Services\WhatsApp\TemplateBodySerializer;
use App\Services\WhatsApp\TemplateContentNormalizer;
use App\Services\WhatsApp\TemplateContentValidator;
use App\Services\WhatsApp\TemplateEditContract;
use App\Services\WhatsApp\TemplateNameCooldown;
use App\Services\WhatsAppVariableResolver;
use App\Support\TemplateVariableMap;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\View;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Actions\BulkActionGroup;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\DeleteBulkAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\RestoreAction;
use Filament\Tables\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class WhatsAppTemplateResource extends BaseResource
{
    protected static ?string $model = WhatsAppTemplate::class;

    protected static ?string $navigationGroup = 'WhatsApp';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Templates';

    protected static ?string $modelLabel = 'Template';

    public const IMMUTABLE_NAME_MESSAGE = TemplateEditContract::IMMUTABLE_NAME_MESSAGE;

    public const DELETE_WARNING = 'This permanently deletes the provider template from Meta/Twilio and its name is locked for 30 days. The local template record is soft-deleted immediately and retained for 30 days.';

    public const BULK_DELETE_WARNING = 'This permanently deletes the selected provider templates from Meta/Twilio and their names are locked for 30 days. The local template records are soft-deleted immediately and retained for 30 days.';

    /** @var array<int, WhatsAppTemplateStatusEnum> */
    public const EDITABLE_CONTENT_STATUSES = TemplateEditContract::EDITABLE_CONTENT_STATUSES;

    public function defaultRolePermissions(): array
    {
        return [
            DefaultRole::MANAGER->value => [
                'view',
                'view_any',
                'reorder',
            ],

            DefaultRole::RECEPTIONIST->value => [],
            DefaultRole::TRAINER->value => [],
        ];
    }

    public static function getNavigationBadge(): ?string
    {
        $tenantId = static::getTenantKey();

        if (! $tenantId) {
            return null;
        }

        return Cache::flexible(WhatsAppTemplate::NAVIGATION_BADGE_CACHE_KEY . $tenantId, [1800, 3600], function () use ($tenantId) {
            /** @var class-string<WhatsAppTemplate> $whatsappTemplateModel */
            $whatsappTemplateModel = static::getModel();

            return (string) $whatsappTemplateModel::query()
                ->where(function (Builder $query) use ($tenantId) {
                    $query->where('gym_id', $tenantId);
                    if (config('services.twilio.use_sandbox')) {
                        $query->orWhereNull('gym_id');
                    }
                })
                ->count();
        }) ?: null;
    }

    public static function isScopedToTenant(): bool
    {
        if (config('services.twilio.use_sandbox')) {
            return false;
        }

        return true;
    }

    /**
     * @return Builder<WhatsAppTemplate>
     */
    public static function getEloquentQuery(): Builder
    {
        $tenantId = static::getTenantKey();

        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ])
            ->where(function (Builder $query) use ($tenantId) {
                $query->where('gym_id', $tenantId);

                if (config('services.twilio.use_sandbox')) {
                    $query->orWhereNull('gym_id');
                }
            });
    }

    public static function form(Form $form): Form
    {
        $providerType = static::providerTypeForCurrentTenant();

        return $form
            ->schema([
                Section::make('Template Rejected')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->iconColor('danger')
                    ->schema([
                        View::make('filament.admin.resources.whatsapp-template-resource.rejection-banner')
                            ->viewData(fn (?WhatsAppTemplate $record): array => [
                                'reason' => $record?->rejection_reason ?? '',
                            ])
                            ->visible(fn (?WhatsAppTemplate $record): bool => filled($record?->rejection_reason)),
                    ])
                    ->visible(fn ($record) => $record?->status === WhatsAppTemplateStatusEnum::REJECTED)
                    ->collapsed(false),

                /**
                 * Default Template Selection (only for create)
                 */
                Section::make('Start from Default Template')
                    ->description('Choose a pre-built template and customize it for your gym')
                    ->icon('heroicon-o-sparkles')
                    ->iconColor('primary')
                    ->schema([
                        Select::make('_default_template')
                            ->label('Select a Default Template')
                            ->placeholder('Choose a template to get started...')
                            ->options(static::getDefaultTemplateOptions())
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                if (blank($state)) {
                                    return;
                                }

                                $templates = static::getDefaultTemplatesForForm();
                                if (isset($templates[$state])) {
                                    $template = $templates[$state];
                                    $templateName = is_string($template['name']) ? $template['name'] : '';

                                    $set('name', $templateName);
                                    $set('display_name', $template['display_name'] ?? ucwords(str_replace('_', ' ', $templateName)));
                                    $set('body', TemplateBodySerializer::markersToHtml(
                                        is_string($template['body'] ?? null) ? $template['body'] : '',
                                    ));
                                    $set('category', $template['category'] ?? TemplateCategoryEnum::UTILITY);

                                    $blueprintHeaderType = $template['header_type'] ?? null;
                                    $set(
                                        'header_type',
                                        $blueprintHeaderType instanceof WhatsAppTemplateHeaderTypeEnum
                                            ? $blueprintHeaderType->value
                                            : ($blueprintHeaderType ?? WhatsAppTemplateHeaderTypeEnum::NONE->value),
                                    );
                                    $set('header_text', $template['header_text'] ?? null);
                                    $set('footer', $template['footer'] ?? null);
                                    $mediaPath = $template['media_path'] ?? null;
                                    $set(
                                        'media_path',
                                        filled($mediaPath) ? [(string) Str::uuid() => $mediaPath] : null,
                                    );
                                    $set('media_filename', $template['media_filename'] ?? null);
                                    $set('media_mime', $template['media_mime'] ?? null);
                                    $set('media_size', $template['media_size'] ?? null);

                                    if (filled($template['variable_placeholder'])) {
                                        $set('variable_placeholder', $template['variable_placeholder']);
                                    }
                                }
                            }),

                        View::make('filament.admin.resources.whatsapp-template-resource.message-preview')
                            ->viewData(function (Get $get): array {
                                $selected = $get('_default_template');
                                $body = '';

                                if (filled($selected)) {
                                    $template = static::getDefaultTemplatesForForm()[$selected] ?? null;
                                    $body = is_array($template) && is_string($template['body'] ?? null)
                                        ? $template['body']
                                        : '';

                                    $body = str_replace(
                                        ['{{1}}', '{{2}}', '{{3}}', '{{4}}', '{{5}}', '{{6}}'],
                                        ['John Doe', 'FitZone Gym', 'March 15, 2026', '₹1,499', '30 days', 'Premium Plan'],
                                        $body,
                                    );
                                }

                                return [
                                    'resolvedBody' => $body,
                                    'heading' => 'Default template preview',
                                    'statusLabel' => 'Blueprint',
                                ];
                            })
                            ->visible(fn (Get $get) => filled($get('_default_template'))),
                    ])
                    ->collapsed()
                    ->visible(fn ($record) => $record === null),

                Section::make('Template Category')
                    ->description('Choose the category that matches your message. Meta approves utility templates faster and charges less than marketing.')
                    ->icon('heroicon-o-tag')
                    ->iconColor('primary')
                    ->schema([
                        Select::make('category')
                            ->options(TemplateCategoryEnum::toSelectArray())
                            ->required()
                            ->default(TemplateCategoryEnum::UTILITY)
                            ->live()
                            ->disabled(fn (?WhatsAppTemplate $record): bool => static::isCategoryLocked($record, $providerType))
                            ->afterStateUpdated(fn (Set $set) => $set('_category_warning_shown', true))
                            ->helperText(fn (?WhatsAppTemplate $record): string => static::categoryHelperText($record, $providerType)),

                        View::make('filament.admin.resources.whatsapp-template-resource.category-guide')
                            ->viewData(fn (Get $get): array => ['category' => $get('category')])
                            ->visible(fn (Get $get): bool => filled($get('category'))),
                    ])
                    ->columns(1)
                    ->collapsible(),

                Section::make('Template Details')
                    ->description('The internal name WhatsApp uses and the friendly name shown in pickers.')
                    ->icon('heroicon-o-identification')
                    ->iconColor('primary')
                    ->schema([
                        View::make('filament.admin.resources.whatsapp-template-resource.content-read-only-hint')
                            ->viewData(fn (?WhatsAppTemplate $record): array => [
                                'hint' => static::readOnlyHint($record, $providerType) ?? '',
                            ])
                            ->visible(fn (?WhatsAppTemplate $record): bool => static::readOnlyHint($record, $providerType) !== null)
                            ->columnSpanFull(),

                        View::make('filament.admin.resources.whatsapp-template-resource.meta-reapproval-hint')
                            ->viewData(fn (?WhatsAppTemplate $record): array => [
                                'hint' => static::reapprovalHint($record, $providerType) ?? '',
                            ])
                            ->visible(fn (?WhatsAppTemplate $record): bool => static::reapprovalHint($record, $providerType) !== null)
                            ->columnSpanFull(),

                        TextInput::make('name')
                            ->required()
                            ->maxLength(255)
                            ->regex('/^[a-z][a-z0-9_]*$/')
                            ->placeholder('e.g., payment_reminder')
                            ->disabled(fn (Get $get, ?WhatsAppTemplate $record): bool => filled($get('_default_template')) || static::isGymOwned($record))
                            ->dehydrated()
                            ->rules([
                                fn (?WhatsAppTemplate $record): Closure => static::nameAvailabilityValidationRule(static::getTenantKey(), $record),
                                fn (?WhatsAppTemplate $record): Closure => static::immutableNameValidationRule($record),
                            ])
                            ->helperText(fn (?WhatsAppTemplate $record): string => static::isGymOwned($record)
                                ? 'This internal name is fixed for life because WhatsApp identifies the template by it.'
                                : 'Lowercase, underscores only. e.g., "payment_reminder", "welcome_message". This is the internal name used by WhatsApp API.'),

                        TextInput::make('display_name')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('e.g., Payment Reminder')
                            ->readOnly(fn (?WhatsAppTemplate $record): bool => static::isContentLocked($record, $providerType))
                            ->helperText('A friendly name for easy identification. This is what you\'ll see in the template picker.'),
                    ])
                    ->columns(2),

                WhatsAppTemplateHeaderSchema::make(
                    $providerType,
                    fn (?WhatsAppTemplate $record): bool => static::isContentLocked($record, $providerType),
                ),

                WhatsAppTemplateFooterSchema::make(
                    $providerType,
                    fn (?WhatsAppTemplate $record): bool => static::isContentLocked($record, $providerType),
                ),

                Section::make('Template Body')
                    ->description('Write your message. Use {{1}}, {{2}}, etc. for dynamic variables like member name, amount, dates.')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->iconColor('primary')
                    ->schema([
                        Grid::make(['default' => 1, 'xl' => 12])
                            ->schema([
                                WhatsAppTemplateBodySchema::make(
                                    fn (?WhatsAppTemplate $record): bool => static::isContentLocked($record, $providerType),
                                )
                                    ->helperText(function (Get $get) {
                                        $body = is_string($get('body'))
                                            ? TemplateBodySerializer::htmlToMarkers($get('body'))
                                            : '';

                                        return view('filament.admin.resources.whatsapp-template-resource.body-counter', [
                                            'charCount' => mb_strlen($body, 'UTF-8'),
                                            'maxLength' => TemplateContentValidator::BODY_MAX_LENGTH,
                                            'variableCount' => preg_match_all('/\{\{\d+\}\}/', $body),
                                        ]);
                                    })
                                    ->columnSpan([
                                        'default' => 1,
                                        'xl' => fn (Get $get): int => filled($get('body')) ? 7 : 12,
                                    ]),

                                View::make('filament.admin.resources.whatsapp-template-resource.message-preview')
                                    ->viewData(function (Get $get): array {
                                        $body = is_string($get('body'))
                                            ? TemplateBodySerializer::htmlToMarkers($get('body'))
                                            : '';
                                        $defaultSampleValues = [
                                            '{{1}}' => 'John Doe',
                                            '{{2}}' => 'FitZone Gym',
                                            '{{3}}' => 'March 15, 2026',
                                            '{{4}}' => '₹1,499',
                                            '{{5}}' => '30 days',
                                            '{{6}}' => 'Premium',
                                        ];

                                        $variablePlaceholder = TemplateVariableMap::body($get('variable_placeholder'));
                                        $sampleValues = [];

                                        foreach (range(1, 20) as $num) {
                                            $key = '{{' . $num . '}}';
                                            if (! str_contains($body, $key)) {
                                                continue;
                                            }

                                            $item = $variablePlaceholder[$num] ?? [];
                                            if (is_array($item) && isset($item[0]) && is_array($item[0])) {
                                                $item = $item[0];
                                            }

                                            if (is_array($item) && isset($item['example']) && filled($item['example'])) {
                                                $sampleValues[$key] = $item['example'];
                                            } elseif (is_array($item) && isset($item['placeholder']) && filled($item['placeholder'])) {
                                                $sampleValues[$key] = $item['placeholder'];
                                            } else {
                                                $sampleValues[$key] = $defaultSampleValues[$key] ?? 'Variable ' . $num;
                                            }
                                        }

                                        return [
                                            'resolvedBody' => str_replace(array_keys($sampleValues), array_values($sampleValues), $body),
                                            'heading' => 'Message preview',
                                            'statusLabel' => 'Draft preview',
                                        ];
                                    })
                                    ->visible(fn (Get $get): bool => filled($get('body')))
                                    ->columnSpan(['default' => 1, 'xl' => 5]),
                            ]),

                        View::make('filament.admin.resources.whatsapp-template-resource.variable-guide'),

                        View::make('filament.admin.resources.whatsapp-template-resource.mapping-header')
                            ->visible(fn (Get $get): bool => static::bodyHasVariables($get('body'))),

                        Grid::make(1)
                            ->schema(function (Get $get, ?WhatsAppTemplate $record) use ($providerType): array {
                                $body = is_string($get('body'))
                                    ? TemplateBodySerializer::htmlToMarkers($get('body'))
                                    : '';
                                $variablesLocked = static::isContentLocked($record, $providerType);
                                preg_match_all('/\{\{(\d+)\}\}/', $body, $matches);
                                $variableNumbers = array_unique($matches[1] ?? []);

                                if (blank($variableNumbers)) {
                                    return [];
                                }

                                $fields = [];
                                $defaultData = [
                                    '1' => ['placeholder' => 'Member Name', 'name' => 'member_name', 'example' => 'John Doe', 'type' => 'text', 'source' => 'member.name'],
                                    '2' => ['placeholder' => 'Gym Name', 'name' => 'gym_name', 'example' => 'FitZone Gym', 'type' => 'text', 'source' => 'gym.name'],
                                    '3' => ['placeholder' => 'Date', 'name' => 'date', 'example' => 'January 15, 2026', 'type' => 'text', 'source' => 'member.membership_end'],
                                    '4' => ['placeholder' => 'Amount', 'name' => 'amount', 'example' => '₹1,499', 'type' => 'number', 'source' => 'payment.formatted_amount'],
                                    '5' => ['placeholder' => 'Time', 'name' => 'time', 'example' => '7:00 AM', 'type' => 'text', 'source' => 'custom'],
                                    '6' => ['placeholder' => 'Plan Name', 'name' => 'plan_name', 'example' => 'Premium Plan', 'type' => 'text', 'source' => 'plan.name'],
                                ];

                                foreach ($variableNumbers as $num) {
                                    $defaults = $defaultData[$num] ?? ['placeholder' => 'Variable ' . $num, 'name' => 'variable_' . $num, 'example' => 'Example ' . $num, 'type' => 'text', 'source' => 'custom'];

                                    $fields[] = Grid::make(['default' => 1, 'md' => 12])
                                        ->extraAttributes(['class' => 'wa-tpl-var-row'])
                                        ->schema([
                                            Placeholder::make('variable_token_' . $num)
                                                ->label('Variable')
                                                ->content(new HtmlString('<span class="wa-tpl-token">{{' . $num . '}}</span>'))
                                                ->columnSpan(['default' => 1, 'md' => 2]),
                                            Select::make('variable_placeholder.body.' . $num . '.source')
                                                ->label('Data source')
                                                ->options(WhatsAppVariableResolver::getGroupedSelectOptions())
                                                ->default($defaults['source'])
                                                ->searchable()
                                                ->disabled($variablesLocked)
                                                ->live()
                                                ->afterStateUpdated(function ($state, Set $set) use ($num) {
                                                    if (! $state) {
                                                        return;
                                                    }

                                                    $sources = WhatsAppVariableResolver::getAvailableDataSources();
                                                    if (isset($sources[$state])) {
                                                        $set('variable_placeholder.body.' . $num . '.example', $sources[$state]['example']);
                                                        $set('variable_placeholder.body.' . $num . '.placeholder', $sources[$state]['label']);
                                                    }
                                                })
                                                ->columnSpan(['default' => 1, 'md' => 4]),
                                            TextInput::make('variable_placeholder.body.' . $num . '.placeholder')
                                                ->label('Label')
                                                ->placeholder($defaults['placeholder'])
                                                ->readOnly($variablesLocked)
                                                ->live(debounce: 500)
                                                ->columnSpan(['default' => 1, 'md' => 2]),
                                            TextInput::make('variable_placeholder.body.' . $num . '.example')
                                                ->label('Sample value')
                                                ->placeholder($defaults['example'])
                                                ->readOnly($variablesLocked)
                                                ->live(debounce: 500)
                                                ->columnSpan(['default' => 1, 'md' => 2]),
                                            Select::make('variable_placeholder.body.' . $num . '.type')
                                                ->label('Type')
                                                ->options([
                                                    'text' => 'Text',
                                                    'number' => 'Number',
                                                    'date' => 'Date',
                                                    'currency' => 'Currency',
                                                ])
                                                ->default($defaults['type'])
                                                ->disabled($variablesLocked)
                                                ->live(debounce: 500)
                                                ->columnSpan(['default' => 1, 'md' => 2]),
                                        ]);
                                }

                                return $fields;
                            })
                            ->visible(fn (Get $get): bool => static::bodyHasVariables($get('body'))),
                    ])
                    ->columns(1),

                Section::make('Settings')
                    ->icon('heroicon-o-cog-6-tooth')
                    ->schema([
                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true)
                            ->helperText('Inactive templates won\'t appear in the broadcast template picker.'),
                    ])
                    ->collapsed()
                    ->columns(1),
            ]);
    }

    private static function bodyHasVariables(mixed $body): bool
    {
        $body = is_string($body) ? TemplateBodySerializer::htmlToMarkers($body) : '';

        return filled($body) && preg_match_all('/\{\{(\d+)\}\}/', $body) > 0;
    }

    public static function table(Table $table): Table
    {
        $tenantProviderType = static::getTenantKey() !== null
            ? WhatsAppProviderFactory::getProviderForGym((int) static::getTenantKey())
            : null;

        return $table
            ->columns([
                TextColumn::make('display_name')
                    ->label('Template')
                    ->searchable()
                    ->sortable()
                    ->description(fn (WhatsAppTemplate $record) => $record->name)
                    ->weight('bold'),

                TextColumn::make('category')
                    ->badge(),

                TextColumn::make('status')
                    ->badge()
                    ->sortable()
                    ->description(fn (WhatsAppTemplate $record): ?string => static::statusDescription($record, $tenantProviderType)),

                TextColumn::make('rejection_reason')
                    ->label('Rejection Reason')
                    ->limit(40)
                    ->tooltip(fn (WhatsAppTemplate $record) => $record->rejection_reason)
                    ->color('danger'),

                TextColumn::make('variable_count')
                    ->label('Variables')
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('usage_count')
                    ->label('Used')
                    ->sortable()
                    ->alignCenter()
                    ->color('gray'),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),

                TextColumn::make('last_used_at')
                    ->label('Last Used')
                    ->since()
                    ->sortable()
                    ->placeholder('Never')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(WhatsAppTemplateStatusEnum::class),
                SelectFilter::make('category')
                    ->options(TemplateCategoryEnum::class),
                TernaryFilter::make('is_default')
                    ->label('Default Templates'),
                TernaryFilter::make('is_active')
                    ->label('Active'),
                TrashedFilter::make(),
            ])
            ->actions([
                ActionGroup::make([
                    Action::make('preview')
                        ->label('Preview')
                        ->icon('heroicon-o-eye')
                        ->color('gray')
                        ->modalHeading('Template Preview')
                        ->modalDescription(fn (WhatsAppTemplate $record) => $record->display_name)
                        ->modalContent(function (WhatsAppTemplate $record) {
                            $sampleValues = [
                                '{{1}}' => 'John Doe',
                                '{{2}}' => 'FitZone Gym',
                                '{{3}}' => 'March 15, 2026',
                                '{{4}}' => '₹1,499',
                                '{{5}}' => '30 days',
                                '{{6}}' => 'Premium Plan',
                            ];
                            $preview = str_replace(array_keys($sampleValues), array_values($sampleValues), e($record->body));
                            $preview = nl2br($preview);

                            $statusColor = match ($record->status) {
                                WhatsAppTemplateStatusEnum::APPROVED => 'emerald',
                                WhatsAppTemplateStatusEnum::PENDING => 'amber',
                                WhatsAppTemplateStatusEnum::REJECTED => 'red',
                                default => 'gray',
                            };

                            return new HtmlString('
                                <div class="space-y-4">
                                    <div class="flex items-center gap-3">
                                        <span class="px-2 py-1 rounded text-xs font-medium bg-' . $statusColor . '-100 text-' . $statusColor . '-700 dark:bg-' . $statusColor . '-900/30 dark:text-' . $statusColor . '-400">'
                                            . $record->status->getLabel() .
                                        '</span>
                                        <span class="px-2 py-1 rounded text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400">'
                                            . ($record->category?->getLabel() ?? TemplateCategoryEnum::UTILITY->getLabel()) .
                                        '</span>
                                    </div>
    
                                    <div class="bg-[#ece5dd] dark:bg-gray-800 rounded-xl p-6 flex justify-center">
                                        <div class="max-w-xs w-full">
                                            <div class="bg-[#e7fedd] dark:bg-emerald-900/40 rounded-lg rounded-tr-none p-3 shadow-sm">
                                                <div class="text-sm text-gray-800 dark:text-gray-200 leading-relaxed">' . $preview . '</div>
                                                <div class="text-[10px] text-gray-400 text-right mt-1">' . now()->format('h:i A') . ' ✓✓</div>
                                            </div>
                                        </div>
                                    </div>
    
                                    <div class="text-xs text-gray-500 dark:text-gray-400 space-y-1">
                                        <p><strong>Internal Name:</strong> <code class="bg-gray-100 dark:bg-gray-800 px-1 rounded">' . e($record->name) . '</code></p>
                                        <p><strong>Variables:</strong> ' . ($record->variable_count > 0 ? $record->variable_count . ' variables' : 'None') . '</p>
                                        <p><strong>Times Used:</strong> ' . number_format($record->usage_count) . '</p>
                                        <p class="italic text-gray-400">Sample values: John Doe, FitZone Gym, March 15, 2026, ₹1,499</p>
                                    </div>
                                    ' . ($record->rejection_reason ? '
                                    <div class="rounded-lg border border-red-200 bg-red-50 dark:border-red-800 dark:bg-red-950/50 p-3">
                                        <div class="font-semibold text-red-600 dark:text-red-400 text-sm">Rejection Reason</div>
                                        <div class="text-red-500 dark:text-red-400 text-sm mt-1">' . e($record->rejection_reason) . '</div>
                                    </div>' : '') . '
                                </div>
                            ');
                        })
                        ->modalSubmitAction(false)
                        ->modalCancelAction(false),

                    Action::make('submit')
                        ->label('Submit for Approval')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('primary')
                        ->requiresConfirmation()
                        ->modalHeading('Submit Template for Meta Approval')
                        ->modalDescription('Your template will be submitted to Meta (WhatsApp) for review. This typically takes a few minutes to a few hours. You\'ll be notified when it\'s approved or rejected.')
                        ->visible(fn (WhatsAppTemplate $record) => $record->status === WhatsAppTemplateStatusEnum::DRAFT && $record->gym_id === static::getTenantKey())
                        ->action(function (WhatsAppTemplate $record) {
                            $result = resolve(SubmitTemplateAction::class)($record);

                            if ($result->success) {
                                Notification::make()
                                    ->success()
                                    ->title('Template Submitted!')
                                    ->body('Your template has been submitted for approval. You\'ll be notified of the result.')
                                    ->send();
                            } else {
                                Log::info('Template submission failed', ['template_id' => $record->id, 'error' => $result->error]);
                                Notification::make()
                                    ->danger()
                                    ->title('Submission Failed')
                                    ->body('Your template has not been submitted for approval.')
                                    ->send();
                            }
                        }),

                    Action::make('resubmit')
                        ->label('Resubmit')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Resubmit Template for Approval')
                        ->modalDescription(fn (WhatsAppTemplate $record) => 'Previous rejection reason: "' . ($record->rejection_reason ?? 'Unknown') . '". Please ensure you\'ve fixed the issue before resubmitting.')
                        ->visible(fn (WhatsAppTemplate $record) => $record->status === WhatsAppTemplateStatusEnum::REJECTED && $record->gym_id === static::getTenantKey())
                        ->action(function (WhatsAppTemplate $record) {
                            $record->update([
                                'status' => WhatsAppTemplateStatusEnum::DRAFT,
                                'rejection_reason' => null,
                            ]);

                            try {
                                $provider = self::getTemplateProvider($record->gym_id);
                                $result = $provider->submitTemplate($record->fresh());

                                if ($result->success) {
                                    Notification::make()
                                        ->success()
                                        ->title('Template Resubmitted!')
                                        ->body('Your template has been resubmitted for approval.')
                                        ->send();
                                } else {
                                    Log::info('Template resubmission failed', ['template_id' => $record->id, 'error' => $result->error]);
                                    Notification::make()
                                        ->danger()
                                        ->title('Resubmission Failed')
                                        ->body('Your updated template has not been submitted for approval.')
                                        ->send();
                                }
                            } catch (InvalidArgumentException|RuntimeException $e) {
                                Log::error('Template resubmission failed with exception', ['template_id' => $record->id, 'error' => $e->getMessage()]);
                                Notification::make()
                                    ->danger()
                                    ->title('Resubmission Failed')
                                    ->body('Your updated template has not been submitted for approval. Please try again later.')
                                    ->send();
                            }
                        }),

                    Action::make('syncStatus')
                        ->label('Sync Status')
                        ->icon('heroicon-o-arrow-path')
                        ->color('gray')
                        ->visible(fn (WhatsAppTemplate $record) => filled($record->twilio_template_sid) && $record->gym_id === static::getTenantKey())
                        ->requiresConfirmation()
                        ->modalHeading('Sync Template Status')
                        ->modalDescription('This will fetch the latest status from Meta/WhatsApp. Use this if your template is stuck in "pending" status.')
                        ->action(function (WhatsAppTemplate $record) {
                            try {
                                $provider = self::getTemplateProvider($record->gym_id);
                                $provider->syncTemplateStatus($record);
                                $record->refresh();

                                Notification::make()
                                    ->info()
                                    ->title('Status Synced')
                                    ->body('Template status: ' . ($record->status?->getLabel() ?? 'Unknown'))
                                    ->send();
                            } catch (InvalidArgumentException|RuntimeException $e) {
                                Log::error('Template status sync failed with exception', ['template_id' => $record->id, 'error' => $e->getMessage()]);
                                Notification::make()
                                    ->danger()
                                    ->title('Status Sync Failed')
                                    ->body('Failed to sync template status. Please try again later.')
                                    ->send();
                            }
                        }),

                    EditAction::make()
                        ->visible(fn (WhatsAppTemplate $record) => ! $record->is_default && $record->gym_id === static::getTenantKey()),

                    DeleteAction::make()
                        ->modalDescription(self::DELETE_WARNING)
                        ->using(function (WhatsAppTemplate $record): bool {
                            return resolve(DeleteTemplateAction::class)($record);
                        })
                        ->visible(fn (WhatsAppTemplate $record) => ! $record->is_default && $record->gym_id === static::getTenantKey()),

                    RestoreAction::make()
                        ->visible(fn (WhatsAppTemplate $record) => ! $record->is_default && $record->trashed() && $record->gym_id === static::getTenantKey()),
                ]),
            ])
            ->bulkActions([
                BulkActionGroup::make([
                    BulkAction::make('submitDrafts')
                        ->label('Submit Drafts for Approval')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('primary')
                        ->requiresConfirmation()
                        ->modalHeading('Submit Drafts for Meta Approval')
                        ->modalDescription('Selected draft templates will be submitted to Meta for review. Only approved templates can be used in broadcasts and automated notifications.')
                        ->modalSubmitActionLabel('Submit Drafts')
                        ->action(function (Collection $records): void {
                            $tenantId = static::getTenantKey();

                            if ($tenantId === null) {
                                return;
                            }

                            resolve(SubmitDraftTemplatesAction::class)->submitSelection($records, $tenantId);
                        }),
                    DeleteBulkAction::make()
                        ->modalDescription(self::BULK_DELETE_WARNING)
                        ->using(function (Collection $records): bool {
                            foreach ($records as $record) {
                                if ($record instanceof WhatsAppTemplate) {
                                    resolve(DeleteTemplateAction::class)($record);
                                }
                            }

                            return true;
                        }),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No Templates Yet')
            ->emptyStateDescription('Create your first WhatsApp template to start sending messages to your members.')
            ->emptyStateIcon('phosphor-chat-text');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWhatsAppTemplates::route('/'),
            'create' => CreateWhatsAppTemplate::route('/create'),
            'edit' => EditWhatsAppTemplate::route('/{record}/edit'),
        ];
    }

    /**
     * @return array<string, string>
     */
    protected static function getDefaultTemplateOptions(): array
    {
        $templates = static::getDefaultTemplatesForForm();
        $options = [];

        foreach ($templates as $template) {
            $rawName = $template['name'] ?? '';
            $rawDisplay = $template['display_name'] ?? null;
            $name = is_scalar($rawName) ? (string) $rawName : '';
            $displayName = is_scalar($rawDisplay) ? (string) $rawDisplay : ucwords(str_replace('_', ' ', $name));
            $options[$name] = $displayName;
        }

        return $options;
    }

    public static function getTemplateProvider(?int $gymId = null): TemplateManagementInterface
    {
        /** @var Gym|null $tenant */
        $tenant = Filament::getTenant();
        $gymId ??= $tenant?->id;

        throw_unless($gymId > 0, RuntimeException::class, 'No tenant context available for provider resolution');

        return WhatsAppProviderFactory::create($gymId);
    }

    public static function isGymOwned(?WhatsAppTemplate $record): bool
    {
        return TemplateEditContract::isGymOwned($record);
    }

    public static function isContentLocked(?WhatsAppTemplate $record, ?string $providerType = null): bool
    {
        return TemplateEditContract::isContentLocked($record, $providerType);
    }

    public static function canEditContent(?WhatsAppTemplate $record, ?string $providerType = null): bool
    {
        return TemplateEditContract::canEditContent($record, $providerType);
    }

    public static function isCategoryLocked(?WhatsAppTemplate $record, ?string $providerType = null): bool
    {
        return TemplateEditContract::isCategoryLocked($record, $providerType);
    }

    public static function canEditCategory(?WhatsAppTemplate $record, ?string $providerType = null): bool
    {
        return TemplateEditContract::canEditCategory($record, $providerType);
    }

    public static function immutableNameValidationRule(?WhatsAppTemplate $record): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if ($record === null || ! static::isGymOwned($record) || blank($value)) {
                return;
            }

            if (! is_string($value) || $value !== $record->name) {
                $fail(static::IMMUTABLE_NAME_MESSAGE);
            }
        };
    }

    public static function nameAvailabilityValidationRule(?int $gymId, ?WhatsAppTemplate $record = null): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($gymId, $record): void {
            if ($gymId === null || ! is_string($value) || blank($value)) {
                return;
            }

            $duplicateExists = WhatsAppTemplate::query()
                ->where('gym_id', $gymId)
                ->where('name', $value)
                ->when($record?->exists, fn (Builder $query) => $query->where('id', '!=', $record->getKey()))
                ->exists();

            if ($duplicateExists) {
                $fail('The name has already been taken.');

                return;
            }

            $availableAfter = TemplateNameCooldown::availableAfter($gymId, $value);

            if ($availableAfter !== null) {
                $fail(TemplateNameCooldown::message($value, $availableAfter));
            }
        };
    }

    /**
     * Enforce the edit contract on the server so a tampered form state cannot
     * rename a Gym template or change content while the provider owns a copy.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function enforceEditConstraints(?WhatsAppTemplate $record, array $data, ?string $providerType = null): array
    {
        return TemplateEditContract::enforceEditConstraints($record, $data, $providerType);
    }

    public static function readOnlyHint(?WhatsAppTemplate $record, ?string $providerType = null): ?string
    {
        return TemplateEditContract::readOnlyHint($record, $providerType);
    }

    public static function reapprovalHint(?WhatsAppTemplate $record, ?string $providerType = null): ?string
    {
        return TemplateEditContract::reapprovalHint($record, $providerType);
    }

    private static function categoryHelperText(?WhatsAppTemplate $record, ?string $providerType): string
    {
        if (
            static::isCategoryLocked($record, $providerType)
            && $record?->status === WhatsAppTemplateStatusEnum::APPROVED
            && TemplateEditContract::resolveProviderType($record, $providerType) === WhatsAppProviderTypeEnum::WABA->value
        ) {
            return TemplateEditContract::META_CATEGORY_LOCKED_MESSAGE;
        }

        return 'Utility covers transactional messages (reminders, updates, confirmations). Marketing is for promotions and offers.';
    }

    /**
     * One short, state-specific hint under the status badge. The page banner
     * already explains the approval rule, so rows only say what this template
     * needs next; the wording lives on the status enum.
     *
     * @param  string|null  $fallbackProviderType  Tenant provider resolved once per table render; null resolves it on demand.
     */
    public static function statusDescription(WhatsAppTemplate $record, ?string $fallbackProviderType = null): ?string
    {
        $status = $record->status;

        if ($status === null) {
            return null;
        }

        if ($status === WhatsAppTemplateStatusEnum::DRAFT) {
            return $record->isEligibleForApprovalSubmission()
                ? $status->getDescription()
                : null;
        }

        $neutralDescription = $status->getDescription();

        if ($neutralDescription === null || $record->gym_id === null) {
            return $neutralDescription;
        }

        $providerType = static::providerTypeForStatusRow($record, $fallbackProviderType);

        return $status->getDescription(
            $providerType !== null ? WhatsAppProviderTypeEnum::tryFrom($providerType) : null
        );
    }

    private static function providerTypeForStatusRow(WhatsAppTemplate $record, ?string $fallbackProviderType): ?string
    {
        if ($record->gym_id === null) {
            return null;
        }

        $fallbackProviderType ??= WhatsAppProviderFactory::getProviderForGym((int) $record->gym_id);

        return WhatsAppProviderFactory::providerTypeForTemplate($record, $fallbackProviderType) ?? $fallbackProviderType;
    }

    /**
     * Normalize template data before saving, filling in null/missing values
     * that Filament's default() and placeholder() don't submit.
     *
     * @param  array<string, mixed>  $data  Form data from create/edit
     * @return array<string, mixed> Normalized data with variables and variable_placeholder fully populated
     */
    public static function normalizeTemplateData(array $data): array
    {
        return TemplateContentNormalizer::normalize($data);
    }

    public static function providerTypeForCurrentTenant(): ?string
    {
        $tenantId = static::getTenantKey();

        return $tenantId !== null ? WhatsAppProviderFactory::getProviderForGym($tenantId) : null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public static function getDefaultTemplatesForForm(): array
    {
        /** @var array<string, array<string, mixed>> */
        return WhatsAppTemplate::getDefaults()
            ->mapWithKeys(fn (WhatsAppTemplate $template): array => [
                $template->name => [
                    'name' => $template->name,
                    'display_name' => $template->display_name,
                    'body' => $template->body,
                    'category' => $template->category,
                    'header_type' => $template->header_type,
                    'header_text' => $template->header_text,
                    'footer' => $template->footer,
                    'media_path' => $template->media_path,
                    'media_filename' => $template->media_filename,
                    'media_mime' => $template->media_mime,
                    'media_size' => $template->media_size,
                    'variable_placeholder' => $template->variable_placeholder,
                    'variables' => $template->variables,
                    'variable_count' => $template->variable_count,
                ],
            ])
            ->all();
    }

    public static function getTenant(): ?Gym
    {
        /** @var Gym|null $tenant */
        $tenant = Filament::getTenant();

        return $tenant;
    }

    public static function getTenantKey(): ?int
    {
        $tenant = static::getTenant();

        return $tenant?->id;
    }
}
