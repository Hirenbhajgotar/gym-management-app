<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\DTOs\WhatsAppTemplates\CreateTemplateData;
use App\DTOs\WhatsAppTemplates\UpdateTemplateData;
use App\Models\Gym;
use App\Services\WhatsAppTemplateService;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\ReusesMigratedTestDatabase;
use Tests\TestCase;

final class WhatsAppTemplateVariableDenseServiceTest extends TestCase
{
    use ReusesMigratedTestDatabase;

    private Gym $gym;

    private WhatsAppTemplateService $templateService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gym = Gym::factory()->create();
        $this->templateService = resolve(WhatsAppTemplateService::class);
    }

    #[Test]
    public function creating_a_template_densely_renumbers_body_tokens_and_rekeys_the_mapping(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'dense_create',
            'display_name' => 'Dense Create',
            'body' => 'Hi {{1}}, your {{3}} ends soon.',
            'category' => 'utility',
            'variable_placeholder' => [
                'header' => [],
                'body' => [
                    1 => [
                        'variable' => '{{1}}',
                        'source' => 'member.name',
                        'placeholder' => 'Member Name',
                        'example' => 'John Doe',
                        'type' => 'text',
                        'name' => 'member_name',
                    ],
                    3 => [
                        'variable' => '{{3}}',
                        'source' => 'member.membership_end',
                        'placeholder' => 'Membership End',
                        'example' => '2027-03-15',
                        'type' => 'text',
                        'name' => 'membership_end',
                    ],
                ],
            ],
        ]));

        $this->assertSame('Hi {{1}}, your {{2}} ends soon.', $template->body);
        $this->assertSame(2, $template->variable_count);

        $bodyMap = $template->getVariablePlaceholders();
        $this->assertSame([1, 2], array_keys($bodyMap));
        $this->assertSame('{{2}}', $bodyMap[2]['variable']);
        $this->assertSame('2027-03-15', $bodyMap[2]['example']);
        $this->assertSame('Hi John Doe, your 2027-03-15 ends soon.', $template->formatted_body);
    }

    #[Test]
    public function updating_a_body_after_deleting_a_middle_variable_renumbers_and_rekeys_the_mapping(): void
    {
        $template = $this->templateService->createTemplate($this->gym->id, CreateTemplateData::fromArray([
            'name' => 'dense_update',
            'display_name' => 'Dense Update',
            'body' => 'Hi {{1}}, your {{2}} ends on {{3}}.',
            'category' => 'utility',
            'variable_placeholder' => [
                'header' => [],
                'body' => [
                    1 => [
                        'variable' => '{{1}}',
                        'source' => 'member.name',
                        'placeholder' => 'Member Name',
                        'example' => 'John Doe',
                        'type' => 'text',
                        'name' => 'member_name',
                    ],
                    2 => [
                        'variable' => '{{2}}',
                        'source' => 'plan.name',
                        'placeholder' => 'Plan Name',
                        'example' => 'Premium Plan',
                        'type' => 'text',
                        'name' => 'plan_name',
                    ],
                    3 => [
                        'variable' => '{{3}}',
                        'source' => 'member.membership_end',
                        'placeholder' => 'Membership End',
                        'example' => '2027-03-15',
                        'type' => 'text',
                        'name' => 'membership_end',
                    ],
                ],
            ],
        ]));

        $updated = $this->templateService->updateTemplate($template, UpdateTemplateData::fromArray([
            'body' => 'Hi {{1}}, your plan ends on {{3}}.',
            'variable_placeholder' => $template->variable_placeholder,
        ]));

        $this->assertSame('Hi {{1}}, your plan ends on {{2}}.', $updated?->body);
        $this->assertSame(2, $updated?->variable_count);

        $bodyMap = $updated?->getVariablePlaceholders() ?? [];
        $this->assertSame([1, 2], array_keys($bodyMap));
        $this->assertSame('{{2}}', $bodyMap[2]['variable']);
        $this->assertSame('member.membership_end', $bodyMap[2]['source']);
        $this->assertSame('2027-03-15', $bodyMap[2]['example']);
        $this->assertArrayNotHasKey(3, $bodyMap);
        $this->assertSame('Hi John Doe, your plan ends on 2027-03-15.', $updated?->formatted_body);
    }
}
