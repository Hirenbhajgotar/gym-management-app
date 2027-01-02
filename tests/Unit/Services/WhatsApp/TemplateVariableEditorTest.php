<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Services\WhatsApp\TemplateVariableEditor;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateVariableEditorTest extends TestCase
{
    #[Test]
    public function next_token_is_one_for_an_empty_component_and_max_plus_one_after_existing_tokens(): void
    {
        $this->assertSame('{{1}}', TemplateVariableEditor::nextToken('body', ''));
        $this->assertSame('{{4}}', TemplateVariableEditor::nextToken('body', 'Hi {{1}}, {{3}} and {{2}}'));
        $this->assertSame('{{1}}', TemplateVariableEditor::nextToken('header', 'Reminder for '));
        $this->assertSame('{{2}}', TemplateVariableEditor::nextToken('header', 'Reminder for {{1}}'));
    }

    #[Test]
    public function next_token_rejects_an_unknown_component(): void
    {
        $this->expectException(InvalidArgumentException::class);

        TemplateVariableEditor::nextToken('footer', 'Hello');
    }

    #[Test]
    public function insert_at_places_text_at_a_multibyte_safe_caret_position(): void
    {
        $this->assertSame(
            'Hi {{1}} there',
            TemplateVariableEditor::insertAt('Hi  there', '{{1}}', 3),
        );
        $this->assertSame(
            '💪 {{1}}',
            TemplateVariableEditor::insertAt('💪 ', '{{1}}'),
        );
    }

    #[Test]
    public function densify_renumbers_dense_token_text_and_rekeys_only_surviving_mapping_entries(): void
    {
        $result = TemplateVariableEditor::densify('Hi {{1}}, {{3}} and {{4}}.', [
            1 => ['variable' => '{{1}}', 'example' => 'One'],
            2 => ['variable' => '{{2}}', 'example' => 'Removed'],
            3 => ['variable' => '{{3}}', 'example' => 'Three'],
            4 => ['variable' => '{{4}}', 'example' => 'Four'],
        ]);

        $this->assertSame('Hi {{1}}, {{2}} and {{3}}.', $result['text']);
        $this->assertSame([1, 2, 3], array_keys($result['map']));
        $this->assertSame('{{1}}', $result['map'][1]['variable']);
        $this->assertSame('One', $result['map'][1]['example']);
        $this->assertSame('{{2}}', $result['map'][2]['variable']);
        $this->assertSame('Three', $result['map'][2]['example']);
        $this->assertSame('{{3}}', $result['map'][3]['variable']);
        $this->assertSame('Four', $result['map'][3]['example']);
    }

    #[Test]
    public function densify_leaves_a_dense_body_unchanged(): void
    {
        $map = [
            1 => ['variable' => '{{1}}', 'example' => 'One'],
            2 => ['variable' => '{{2}}', 'example' => 'Two'],
        ];

        $result = TemplateVariableEditor::densify('Hi {{1}} and {{2}}.', $map);

        $this->assertSame('Hi {{1}} and {{2}}.', $result['text']);
        $this->assertSame($map, $result['map']);
    }
}
