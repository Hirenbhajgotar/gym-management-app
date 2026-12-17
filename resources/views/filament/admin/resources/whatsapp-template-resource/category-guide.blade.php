@php
    use App\Enums\TemplateCategoryEnum;

    $resolvedCategory = $category instanceof TemplateCategoryEnum
        ? $category
        : (is_string($category) ? TemplateCategoryEnum::tryFrom($category) : null);

    $guides = [
        TemplateCategoryEnum::UTILITY->value => [
            'tone' => 'success',
            'icon' => 'heroicon-o-wrench-screwdriver',
            'title' => 'Utility template best practices',
            'items' => [
                ['Keep it informational', 'payment reminders, membership expiry, class schedules, booking confirmations'],
                ['Avoid emojis', 'Excessive emojis may cause Meta to recategorize your template as marketing'],
                ['No promotional content', 'Don\'t include offers, discounts, or "limited time" language'],
                ['No call-to-action selling', 'Avoid "Buy now", "Get 50% off", "Special offer" type phrases'],
                ['Be factual', 'Stick to facts: dates, amounts, names, statuses'],
            ],
            'note_icon' => 'heroicon-o-exclamation-triangle',
            'note_lead' => 'Warning:',
            'note' => 'If Meta detects promotional language in a utility template, it will be recategorized as marketing. This adds extra charges and delivery delays.',
        ],
        TemplateCategoryEnum::MARKETING->value => [
            'tone' => 'warning',
            'icon' => 'heroicon-o-megaphone',
            'title' => 'Marketing template limitations',
            'items' => [
                ['Cannot be used for bulk broadcasts', 'Marketing templates have strict sending limits from Meta and are not suitable for mass messaging'],
                ['Slower delivery', 'Marketing messages may take longer to deliver compared to utility messages'],
                ['Higher cost per message', 'Meta charges more for marketing conversations'],
                ['Users can opt out', 'Recipients can block marketing messages, reducing your reach over time'],
                ['Quality rating impact', 'Low engagement or blocks can lower your quality rating, further limiting sends'],
            ],
            'note_icon' => 'heroicon-o-no-symbol',
            'note_lead' => 'Recommendation:',
            'note' => 'Use utility templates for transactional messages like reminders, updates, and confirmations. Only use marketing for genuine promotional campaigns.',
        ],
        TemplateCategoryEnum::AUTHENTICATION->value => [
            'tone' => 'info',
            'icon' => 'heroicon-o-key',
            'title' => 'Authentication template limitations',
            'items' => [
                ['Cannot be used for bulk broadcasts', 'Authentication templates have strict sending limits from Meta and are not suitable for mass messaging'],
                ['Slower delivery', 'Authentication messages may take longer to deliver compared to utility messages'],
                ['Higher cost per message', 'Meta charges more for authentication conversations'],
                ['Users can opt out', 'Recipients can block authentication messages, reducing your reach over time'],
                ['Quality rating impact', 'Low engagement or blocks can lower your quality rating, further limiting sends'],
            ],
            'note_icon' => 'heroicon-o-no-symbol',
            'note_lead' => 'Recommendation:',
            'note' => 'Use authentication templates for OTP, verification codes, and security-related messages. Only use authentication for genuine authentication purposes.',
        ],
    ];

    $guide = $resolvedCategory !== null ? ($guides[$resolvedCategory->value] ?? null) : null;
@endphp

@if ($guide)
    <div class="wa-tpl-guide wa-tpl-guide--{{ $guide['tone'] }}">
        <span class="wa-tpl-guide-icon" aria-hidden="true">
            <x-filament::icon :icon="$guide['icon']" />
        </span>

        <div class="wa-tpl-guide-content">
            <p class="wa-tpl-guide-title">{{ $guide['title'] }}</p>

            <ul class="wa-tpl-guide-list">
                @foreach ($guide['items'] as [$lead, $text])
                    <li><strong>{{ $lead }}</strong> — {{ $text }}</li>
                @endforeach
            </ul>

            <div class="wa-tpl-guide-note">
                <x-filament::icon :icon="$guide['note_icon']" aria-hidden="true" />
                <span><strong>{{ $guide['note_lead'] }}</strong> {{ $guide['note'] }}</span>
            </div>
        </div>
    </div>
@endif
