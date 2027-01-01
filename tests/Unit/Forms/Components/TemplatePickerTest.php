<?php

declare(strict_types=1);

namespace Tests\Unit\Forms\Components;

use App\Forms\Components\TemplatePicker;
use Illuminate\Support\Collection;
use Tests\TestCase;

class TemplatePickerTest extends TestCase
{
    public function test_template_picker_evaluates_templates(): void
    {
        $templates = [
            ['id' => 1, 'name' => 'template_one', 'display_name' => 'Template One', 'body' => 'Body 1'],
            ['id' => 2, 'name' => 'template_two', 'display_name' => 'Template Two', 'body' => 'Body 2'],
        ];

        $picker = TemplatePicker::make('template_id')
            ->templates($templates);

        $resolved = $picker->getTemplates();

        $this->assertCount(2, $resolved);
        $this->assertEquals('1', $resolved[0]['id']);
        $this->assertEquals('Template One', $resolved[0]['title']);
    }

    public function test_template_picker_builds_normalized_cards(): void
    {
        $picker = TemplatePicker::make('template_id')
            ->templates([
                [
                    'id' => 7,
                    'display_name' => 'Promo Offer',
                    'body' => 'Get 20% off today.',
                    'category' => 'marketing',
                    'variable_count' => 2,
                ],
            ]);

        $cards = $picker->getCards();

        $this->assertCount(1, $cards);
        $this->assertSame('7', $cards[0]['id']);
        $this->assertSame('Promo Offer', $cards[0]['title']);
        $this->assertSame('Get 20% off today.', $cards[0]['body']);
        $this->assertSame('Marketing', $cards[0]['badge']);
        $this->assertSame('bg-amber-100 text-amber-800 dark:bg-amber-900/70 dark:text-amber-200', $cards[0]['badge_classes']);
        $this->assertSame(2, $cards[0]['variable_count']);
        $this->assertSame('promo offer get 20% off today. marketing', $cards[0]['search_text']);
    }

    public function test_template_picker_counts_body_variables_from_canonical_map(): void
    {
        $picker = TemplatePicker::make('template_id')
            ->templates([
                [
                    'id' => 8,
                    'display_name' => 'Canonical Template',
                    'body' => 'Hi {{1}} and {{2}}.',
                    'variable_placeholder' => [
                        'header' => [1 => ['source' => 'custom']],
                        'body' => [
                            1 => ['source' => 'custom'],
                            2 => ['source' => 'custom'],
                        ],
                    ],
                ],
            ]);

        $cards = $picker->getCards();

        $this->assertSame(2, $cards[0]['variable_count']);
    }

    public function test_template_picker_accepts_collection(): void
    {
        $templatesArray = [
            ['id' => 1, 'name' => 'template_one', 'display_name' => 'Template One', 'body' => 'Body 1'],
        ];

        $collection = new Collection($templatesArray);

        $picker = TemplatePicker::make('template_id')
            ->templates($collection);

        $resolved = $picker->getTemplates();

        $this->assertCount(1, $resolved);
        $this->assertEquals('1', $resolved[0]['id']);
        $this->assertEquals('Template One', $resolved[0]['title']);
    }
}
