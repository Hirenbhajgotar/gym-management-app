<?php

declare(strict_types=1);

namespace Tests\Unit\Resources;

use App\Enums\WhatsAppTemplateStatusEnum;
use App\Filament\Admin\Resources\WhatsAppTemplateResource;
use App\Models\WhatsAppTemplate;
use App\Providers\WhatsAppProviderFactory;
use Closure;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WhatsAppTemplateResourceTest extends TestCase
{
    public function test_normalize_template_data_handles_livewire_wrapped_array_and_missing_name(): void
    {
        $data = [
            'body' => 'Hi {{1}}, this is a reminder that your membership payment of ₹{{2}} for {{3}} is due on {{4}}.',
            'variable_placeholder' => [
                '1' => [
                    ['name' => 'member_name', 'type' => 'text', 'source' => 'custom', 'example' => 'John', 'placeholder' => 'Custom Value'],
                    ['s' => 'arr'],
                ],
                '2' => [
                    ['type' => 'currency', 'source' => 'custom', 'example' => '100', 'placeholder' => 'Amount'],
                    ['s' => 'arr'],
                ],
            ],
        ];

        $normalized = WhatsAppTemplateResource::normalizeTemplateData($data);

        $this->assertEquals(4, $normalized['variable_count']);

        /** @var array{header: array<array-key, mixed>, body: array<int|string, array<string, mixed>>} $variablePlaceholder */
        $variablePlaceholder = $normalized['variable_placeholder'];
        $this->assertSame(['header', 'body'], array_keys($variablePlaceholder));
        $this->assertSame([], $variablePlaceholder['header']);

        $placeholders = $variablePlaceholder['body'];

        // Check variable 1 (Livewire wrapped with name)
        $this->assertSame('{{1}}', $placeholders[1]['variable']);
        $this->assertSame('member_name', $placeholders[1]['name']);
        $this->assertSame('John', $placeholders[1]['example']);
        $this->assertSame('Custom Value', $placeholders[1]['placeholder']);

        // Check variable 2 (Livewire wrapped, missing name key - falls back to default 'gym_name')
        $this->assertSame('{{2}}', $placeholders[2]['variable']);
        $this->assertSame('gym_name', $placeholders[2]['name']);
        $this->assertSame('100', $placeholders[2]['example']);

        /** @var array<int, array<string, mixed>> $variables */
        $variables = $normalized['variables'];

        // Check variables summary list
        $this->assertCount(4, $variables);
        $this->assertSame('member_name', $variables[0]['name']);
        $this->assertSame('gym_name', $variables[1]['name']);
    }

    public function test_normalize_template_data_handles_flat_array_missing_keys(): void
    {
        $data = [
            'body' => 'Welcome {{1}} to {{2}}.',
            'variable_placeholder' => [
                '1' => [
                    'source' => 'member.name',
                    'placeholder' => 'Member Name',
                ],
            ],
        ];

        $normalized = WhatsAppTemplateResource::normalizeTemplateData($data);

        $this->assertEquals(2, $normalized['variable_count']);

        /** @var array{header: array<array-key, mixed>, body: array<int|string, array<string, mixed>>} $variablePlaceholder */
        $variablePlaceholder = $normalized['variable_placeholder'];
        $this->assertSame(['header', 'body'], array_keys($variablePlaceholder));
        $this->assertSame([], $variablePlaceholder['header']);

        $placeholders = $variablePlaceholder['body'];

        $this->assertSame('member_name', $placeholders[1]['name']);
        $this->assertSame('member.name', $placeholders[1]['source']);
        $this->assertSame('gym_name', $placeholders[2]['name']);
    }

    /**
     * @return array<string, array{status: WhatsAppTemplateStatusEnum}>
     */
    public static function gymTemplateStatuses(): array
    {
        return [
            'draft' => ['status' => WhatsAppTemplateStatusEnum::DRAFT],
            'rejected' => ['status' => WhatsAppTemplateStatusEnum::REJECTED],
            'pending' => ['status' => WhatsAppTemplateStatusEnum::PENDING],
            'in review' => ['status' => WhatsAppTemplateStatusEnum::IN_REVIEW],
            'approved' => ['status' => WhatsAppTemplateStatusEnum::APPROVED],
            'disabled' => ['status' => WhatsAppTemplateStatusEnum::DISABLED],
            'unsubmitted' => ['status' => WhatsAppTemplateStatusEnum::UNSUBMITTED],
        ];
    }

    #[Test]
    #[DataProvider('gymTemplateStatuses')]
    public function gym_template_name_is_rejected_on_edit_for_every_status(WhatsAppTemplateStatusEnum $status): void
    {
        $template = new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'body' => 'Hi {{1}}, your payment is due.',
            'category' => 'utility',
            'status' => $status,
            'is_default' => false,
        ]);

        try {
            WhatsAppTemplateResource::enforceEditConstraints($template, [
                'name' => 'renamed_template',
                'body' => 'Hi {{1}}, changed body.',
            ]);
            $this->fail('Renaming a gym-owned template should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
            $this->assertSame(
                WhatsAppTemplateResource::IMMUTABLE_NAME_MESSAGE,
                $exception->errors()['name'][0]
            );
        }
    }

    #[Test]
    public function name_validation_rule_rejects_a_changed_gym_template_name(): void
    {
        $template = new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'payment_reminder',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);

        $failures = [];
        $fail = function (string $message) use (&$failures): void {
            $failures[] = $message;
        };

        $rule = WhatsAppTemplateResource::immutableNameValidationRule($template);
        $this->assertInstanceOf(Closure::class, $rule);

        $rule('name', 'payment_reminder', $fail);
        $this->assertSame([], $failures);

        $rule('name', 'renamed_template', $fail);
        $this->assertSame([WhatsAppTemplateResource::IMMUTABLE_NAME_MESSAGE], $failures);
    }

    #[Test]
    public function default_blueprint_names_remain_editable(): void
    {
        $blueprint = new WhatsAppTemplate([
            'gym_id' => null,
            'name' => 'payment_reminder',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'is_default' => true,
        ]);

        $this->assertFalse(WhatsAppTemplateResource::isGymOwned($blueprint));
        $this->assertTrue(WhatsAppTemplateResource::canEditContent($blueprint));

        $failures = [];
        $rule = WhatsAppTemplateResource::immutableNameValidationRule($blueprint);
        $rule('name', 'renamed_blueprint', function (string $message) use (&$failures): void {
            $failures[] = $message;
        });
        $this->assertSame([], $failures);

        $data = WhatsAppTemplateResource::enforceEditConstraints($blueprint, [
            'name' => 'renamed_blueprint',
            'body' => 'Updated blueprint body.',
        ]);

        $this->assertSame('renamed_blueprint', $data['name']);
        $this->assertSame('Updated blueprint body.', $data['body']);
    }

    #[Test]
    public function approval_submission_eligibility_requires_a_non_deleted_gym_owned_draft(): void
    {
        $draft = new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'draft_template',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);

        $this->assertTrue($draft->isEligibleForApprovalSubmission());

        foreach ([
            WhatsAppTemplateStatusEnum::PENDING,
            WhatsAppTemplateStatusEnum::APPROVED,
            WhatsAppTemplateStatusEnum::REJECTED,
            WhatsAppTemplateStatusEnum::DISABLED,
            WhatsAppTemplateStatusEnum::IN_REVIEW,
            WhatsAppTemplateStatusEnum::UNSUBMITTED,
        ] as $status) {
            $template = new WhatsAppTemplate([
                'gym_id' => 1,
                'name' => 'status_template',
                'status' => $status,
            ]);

            $this->assertFalse($template->isEligibleForApprovalSubmission());
        }

        $blueprint = new WhatsAppTemplate([
            'gym_id' => null,
            'name' => 'blueprint_template',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);

        $this->assertFalse($blueprint->isEligibleForApprovalSubmission());

        $gymOwnedDefault = new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'default_marked_draft',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);
        $gymOwnedDefault->is_default = true;

        $this->assertFalse($gymOwnedDefault->isEligibleForApprovalSubmission());

        $deletedDraft = new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'deleted_draft',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);
        $deletedDraft->deleted_at = now();

        $this->assertFalse($deletedDraft->isEligibleForApprovalSubmission());
    }

    /**
     * @return array<string, array{status: WhatsAppTemplateStatusEnum, provider: ?string, hint: ?string}>
     */
    public static function statusDescriptions(): array
    {
        $meta = WhatsAppProviderFactory::PROVIDER_META;
        $twilio = WhatsAppProviderFactory::PROVIDER_TWILIO;

        return [
            'meta draft' => ['status' => WhatsAppTemplateStatusEnum::DRAFT, 'provider' => $meta, 'hint' => 'Not submitted — submit it for approval.'],
            'meta pending' => ['status' => WhatsAppTemplateStatusEnum::PENDING, 'provider' => $meta, 'hint' => 'Waiting for Meta review — usually a few hours.'],
            'meta in review' => ['status' => WhatsAppTemplateStatusEnum::IN_REVIEW, 'provider' => $meta, 'hint' => 'Under Meta review — no action needed.'],
            'meta rejected' => ['status' => WhatsAppTemplateStatusEnum::REJECTED, 'provider' => $meta, 'hint' => 'Meta rejected it — fix the content, then resubmit.'],
            'meta disabled' => ['status' => WhatsAppTemplateStatusEnum::DISABLED, 'provider' => $meta, 'hint' => 'Paused or disabled by Meta — not usable.'],
            'meta approved' => ['status' => WhatsAppTemplateStatusEnum::APPROVED, 'provider' => $meta, 'hint' => null],
            'meta unsubmitted' => ['status' => WhatsAppTemplateStatusEnum::UNSUBMITTED, 'provider' => $meta, 'hint' => null],
            'twilio draft' => ['status' => WhatsAppTemplateStatusEnum::DRAFT, 'provider' => $twilio, 'hint' => 'Not submitted — submit it for approval.'],
            'twilio pending' => ['status' => WhatsAppTemplateStatusEnum::PENDING, 'provider' => $twilio, 'hint' => 'Waiting for Twilio approval — usually a few hours.'],
            'twilio in review' => ['status' => WhatsAppTemplateStatusEnum::IN_REVIEW, 'provider' => $twilio, 'hint' => 'Under Twilio review — no action needed.'],
            'twilio rejected' => ['status' => WhatsAppTemplateStatusEnum::REJECTED, 'provider' => $twilio, 'hint' => 'Twilio rejected it — fix the content, then resubmit.'],
            'twilio disabled' => ['status' => WhatsAppTemplateStatusEnum::DISABLED, 'provider' => $twilio, 'hint' => 'Paused or disabled by Twilio — not usable.'],
            'twilio approved' => ['status' => WhatsAppTemplateStatusEnum::APPROVED, 'provider' => $twilio, 'hint' => null],
        ];
    }

    #[Test]
    #[DataProvider('statusDescriptions')]
    public function status_column_describes_what_each_state_needs_next(
        WhatsAppTemplateStatusEnum $status,
        ?string $provider,
        ?string $hint
    ): void {
        $template = $this->gymTemplate($status);

        $this->assertSame($hint, WhatsAppTemplateResource::statusDescription($template, $provider));
    }

    #[Test]
    public function status_description_uses_the_templates_own_provider_over_the_gym_fallback(): void
    {
        $metaOwnedTemplate = $this->gymTemplate(WhatsAppTemplateStatusEnum::PENDING);
        $metaOwnedTemplate->meta_template_id = 'meta-template-123';

        $twilioOwnedTemplate = $this->gymTemplate(WhatsAppTemplateStatusEnum::REJECTED);
        $twilioOwnedTemplate->twilio_template_sid = 'HX123456';

        $this->assertSame(
            'Waiting for Meta review — usually a few hours.',
            WhatsAppTemplateResource::statusDescription($metaOwnedTemplate, WhatsAppProviderFactory::PROVIDER_TWILIO)
        );

        $this->assertSame(
            'Twilio rejected it — fix the content, then resubmit.',
            WhatsAppTemplateResource::statusDescription($twilioOwnedTemplate, WhatsAppProviderFactory::PROVIDER_META)
        );
    }

    #[Test]
    public function status_description_stays_blank_for_blueprints_and_deleted_drafts(): void
    {
        $blueprintDraft = new WhatsAppTemplate([
            'gym_id' => null,
            'name' => 'blueprint_draft',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);

        $deletedDraft = new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'deleted_draft',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
        ]);
        $deletedDraft->deleted_at = now();

        $this->assertNull(WhatsAppTemplateResource::statusDescription($blueprintDraft));
        $this->assertNull(WhatsAppTemplateResource::statusDescription($deletedDraft));
    }

    #[Test]
    public function blueprint_status_description_uses_provider_neutral_wording(): void
    {
        $blueprint = new WhatsAppTemplate([
            'gym_id' => null,
            'name' => 'blueprint_pending',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
        ]);

        $this->assertSame(
            'Waiting for review — usually a few hours.',
            WhatsAppTemplateResource::statusDescription($blueprint, WhatsAppProviderFactory::PROVIDER_TWILIO)
        );
    }

    #[Test]
    public function copied_default_templates_are_gym_owned_and_keep_their_name_immutable(): void
    {
        $copy = new WhatsAppTemplate([
            'gym_id' => 7,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'body' => 'Hi {{1}}, your payment is due.',
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'is_default' => false,
        ]);

        $this->assertTrue(WhatsAppTemplateResource::isGymOwned($copy));

        $this->expectException(ValidationException::class);

        WhatsAppTemplateResource::enforceEditConstraints($copy, [
            'name' => 'renamed_copy',
        ]);
    }

    #[Test]
    #[DataProvider('editableStatuses')]
    public function content_is_editable_for_draft_and_rejected_gym_templates(WhatsAppTemplateStatusEnum $status): void
    {
        $template = $this->gymTemplate($status);

        $this->assertTrue(WhatsAppTemplateResource::canEditContent($template));
        $this->assertNull(WhatsAppTemplateResource::readOnlyHint($template));

        $data = WhatsAppTemplateResource::enforceEditConstraints($template, [
            'body' => 'Hi {{1}}, changed body.',
            'display_name' => 'Changed Display Name',
            'category' => 'marketing',
            'variable_placeholder' => ['1' => ['source' => 'custom']],
            'variables' => [['name' => 'member_name']],
            'variable_count' => 1,
        ]);

        $this->assertSame('Hi {{1}}, changed body.', $data['body']);
        $this->assertSame('Changed Display Name', $data['display_name']);
        $this->assertSame('marketing', $data['category']);
        $this->assertSame(['1' => ['source' => 'custom']], $data['variable_placeholder']);
    }

    #[Test]
    #[DataProvider('lockedStatuses')]
    public function content_changes_are_discarded_for_locked_gym_templates(WhatsAppTemplateStatusEnum $status): void
    {
        $template = $this->gymTemplate($status);

        $this->assertFalse(WhatsAppTemplateResource::canEditContent($template));
        $this->assertStringContainsString(
            $status->getLabel(),
            (string) WhatsAppTemplateResource::readOnlyHint($template)
        );

        $data = WhatsAppTemplateResource::enforceEditConstraints($template, [
            'body' => 'Hi {{1}}, changed body.',
            'display_name' => 'Changed Display Name',
            'category' => 'marketing',
            'variable_placeholder' => ['2' => ['source' => 'custom']],
            'variables' => [['name' => 'gym_name']],
            'variable_count' => 1,
        ]);

        $this->assertSame('Hi {{1}}, original body.', $data['body']);
        $this->assertSame('Original Display Name', $data['display_name']);
        $this->assertSame($template->category, $data['category']);
        $this->assertSame([
            'header' => [],
            'body' => [
                '1' => ['source' => 'member.name', 'example' => 'John'],
            ],
        ], $data['variable_placeholder']);
        $this->assertSame($template->variables, $data['variables']);
        $this->assertSame($template->variable_count, $data['variable_count']);
    }

    #[Test]
    public function create_forms_have_full_content_editability(): void
    {
        $this->assertTrue(WhatsAppTemplateResource::canEditContent(null));
        $this->assertNull(WhatsAppTemplateResource::readOnlyHint(null));
        $this->assertSame(
            ['body' => 'new body'],
            WhatsAppTemplateResource::enforceEditConstraints(null, ['body' => 'new body'])
        );
    }

    /**
     * @return array<string, array{status: WhatsAppTemplateStatusEnum}>
     */
    public static function editableStatuses(): array
    {
        return [
            'draft' => ['status' => WhatsAppTemplateStatusEnum::DRAFT],
            'rejected' => ['status' => WhatsAppTemplateStatusEnum::REJECTED],
        ];
    }

    /**
     * @return array<string, array{status: WhatsAppTemplateStatusEnum}>
     */
    public static function lockedStatuses(): array
    {
        return [
            'pending' => ['status' => WhatsAppTemplateStatusEnum::PENDING],
            'in review' => ['status' => WhatsAppTemplateStatusEnum::IN_REVIEW],
            'disabled' => ['status' => WhatsAppTemplateStatusEnum::DISABLED],
            'unsubmitted' => ['status' => WhatsAppTemplateStatusEnum::UNSUBMITTED],
        ];
    }

    #[Test]
    public function meta_approved_templates_allow_content_edits_but_keep_the_category_locked(): void
    {
        $template = $this->gymTemplate(WhatsAppTemplateStatusEnum::APPROVED);
        $template->meta_template_id = 'meta-template-123';

        $this->assertTrue(WhatsAppTemplateResource::canEditContent($template));
        $this->assertFalse(WhatsAppTemplateResource::isContentLocked($template));
        $this->assertFalse(WhatsAppTemplateResource::canEditCategory($template));
        $this->assertTrue(WhatsAppTemplateResource::isCategoryLocked($template));
        $this->assertNull(WhatsAppTemplateResource::readOnlyHint($template));
        $this->assertStringContainsString(
            'ADR-0025 DEC-002 amendment',
            (string) WhatsAppTemplateResource::reapprovalHint($template),
        );

        $data = WhatsAppTemplateResource::enforceEditConstraints($template, [
            'body' => 'Hi {{1}}, updated body.',
            'display_name' => 'Updated Display Name',
            'category' => 'marketing',
            'header_type' => 'text',
            'header_text' => 'Updated header',
            'footer' => 'Updated footer',
        ]);

        $this->assertSame('Hi {{1}}, updated body.', $data['body']);
        $this->assertSame('Updated Display Name', $data['display_name']);
        $this->assertSame('text', $data['header_type']);
        $this->assertSame('Updated header', $data['header_text']);
        $this->assertSame('Updated footer', $data['footer']);
        $this->assertSame($template->category, $data['category']);
    }

    private function gymTemplate(WhatsAppTemplateStatusEnum $status): WhatsAppTemplate
    {
        return new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'payment_reminder',
            'display_name' => 'Original Display Name',
            'body' => 'Hi {{1}}, original body.',
            'category' => 'utility',
            'status' => $status,
            'variable_placeholder' => ['1' => ['source' => 'member.name', 'example' => 'John']],
            'variables' => [['name' => 'member_name', 'format' => 'text', 'example' => 'John']],
            'variable_count' => 1,
        ]);
    }
}
