<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Enums\TemplateCategoryEnum;
use App\Enums\WhatsAppProviderTypeEnum;
use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateEditContract;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateEditContractProviderStatusTest extends TestCase
{
    #[Test]
    public function meta_approved_templates_unlock_content_but_keep_the_category_locked(): void
    {
        $template = $this->metaTemplate(WhatsAppTemplateStatusEnum::APPROVED);

        $this->assertTrue(TemplateEditContract::canEditContent($template));
        $this->assertFalse(TemplateEditContract::isContentLocked($template));
        $this->assertFalse(TemplateEditContract::canEditCategory($template));
        $this->assertTrue(TemplateEditContract::isCategoryLocked($template));

        $data = TemplateEditContract::enforceEditConstraints($template, [
            'body' => 'Updated body',
            'display_name' => 'Updated Display Name',
            'category' => TemplateCategoryEnum::MARKETING->value,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Updated header',
            'footer' => 'Updated footer',
        ]);

        $this->assertSame('Updated body', $data['body']);
        $this->assertSame('Updated Display Name', $data['display_name']);
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT->value, $data['header_type']);
        $this->assertSame('Updated header', $data['header_text']);
        $this->assertSame('Updated footer', $data['footer']);
        $this->assertSame(TemplateCategoryEnum::UTILITY, $data['category']);
    }

    #[Test]
    public function meta_approved_templates_still_reject_a_renamed_template(): void
    {
        $template = $this->metaTemplate(WhatsAppTemplateStatusEnum::APPROVED);

        try {
            TemplateEditContract::enforceEditConstraints($template, [
                'name' => 'renamed_template',
                'body' => 'Updated body',
            ]);
            $this->fail('Renaming a gym-owned template must stay rejected for every status.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                [TemplateEditContract::IMMUTABLE_NAME_MESSAGE],
                $exception->errors()['name'] ?? [],
            );
        }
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
    #[DataProvider('lockedStatuses')]
    public function locked_meta_statuses_are_read_only_and_preserve_all_content_fields(WhatsAppTemplateStatusEnum $status): void
    {
        $template = $this->metaTemplate($status, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Original header {{1}}',
            'footer' => 'Original footer',
        ]);

        $this->assertFalse(TemplateEditContract::canEditContent($template));
        $this->assertTrue(TemplateEditContract::isContentLocked($template));
        $this->assertFalse(TemplateEditContract::canEditCategory($template));
        $this->assertTrue(TemplateEditContract::isCategoryLocked($template));

        $data = TemplateEditContract::enforceEditConstraints($template, [
            'body' => 'Tampered body',
            'display_name' => 'Tampered Display Name',
            'category' => TemplateCategoryEnum::MARKETING->value,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'header_text' => 'Tampered header',
            'footer' => 'Tampered footer',
            'variable_placeholder' => ['header' => [], 'body' => ['2' => ['source' => 'custom']]],
            'variables' => [['name' => 'gym_name']],
            'variable_count' => 9,
        ]);

        $this->assertSame($template->body, $data['body']);
        $this->assertSame($template->display_name, $data['display_name']);
        $this->assertSame($template->category, $data['category']);
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $data['header_type']);
        $this->assertSame('Original header {{1}}', $data['header_text']);
        $this->assertSame('Original footer', $data['footer']);
        $this->assertSame($template->variable_placeholder, $data['variable_placeholder']);
        $this->assertSame($template->variables, $data['variables']);
        $this->assertSame($template->variable_count, $data['variable_count']);
    }

    #[Test]
    public function twilio_approved_templates_remain_locked(): void
    {
        $template = $this->twilioTemplate(WhatsAppTemplateStatusEnum::APPROVED, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE,
            'header_text' => null,
            'footer' => 'Original footer',
        ]);

        $this->assertFalse(TemplateEditContract::canEditContent($template));
        $this->assertTrue(TemplateEditContract::isContentLocked($template));
        $this->assertFalse(TemplateEditContract::canEditCategory($template));

        $data = TemplateEditContract::enforceEditConstraints($template, [
            'body' => 'Tampered body',
            'display_name' => 'Tampered Display Name',
            'category' => TemplateCategoryEnum::MARKETING->value,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Tampered header',
            'footer' => 'Tampered footer',
        ]);

        $this->assertSame($template->body, $data['body']);
        $this->assertSame($template->display_name, $data['display_name']);
        $this->assertSame($template->category, $data['category']);
        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::NONE, $data['header_type']);
        $this->assertNull($data['header_text']);
        $this->assertSame('Original footer', $data['footer']);
    }

    /**
     * @return array<string, array{provider: WhatsAppProviderTypeEnum, status: WhatsAppTemplateStatusEnum}>
     */
    public static function draftAndRejectedProviderMatrix(): array
    {
        return [
            'meta draft' => ['provider' => WhatsAppProviderTypeEnum::WABA, 'status' => WhatsAppTemplateStatusEnum::DRAFT],
            'meta rejected' => ['provider' => WhatsAppProviderTypeEnum::WABA, 'status' => WhatsAppTemplateStatusEnum::REJECTED],
            'twilio draft' => ['provider' => WhatsAppProviderTypeEnum::TWILIO, 'status' => WhatsAppTemplateStatusEnum::DRAFT],
            'twilio rejected' => ['provider' => WhatsAppProviderTypeEnum::TWILIO, 'status' => WhatsAppTemplateStatusEnum::REJECTED],
        ];
    }

    #[Test]
    #[DataProvider('draftAndRejectedProviderMatrix')]
    public function draft_and_rejected_templates_are_editable_on_both_providers(
        WhatsAppProviderTypeEnum $provider,
        WhatsAppTemplateStatusEnum $status
    ): void {
        $template = $provider === WhatsAppProviderTypeEnum::WABA
            ? $this->metaTemplate($status)
            : $this->twilioTemplate($status);

        $this->assertTrue(TemplateEditContract::canEditContent($template));
        $this->assertFalse(TemplateEditContract::isContentLocked($template));
        $this->assertTrue(TemplateEditContract::canEditCategory($template));
        $this->assertFalse(TemplateEditContract::isCategoryLocked($template));
    }

    #[Test]
    public function provider_type_fallback_is_consulted_when_a_row_has_no_provider_identifier(): void
    {
        $unidentified = new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'body' => 'Hi {{1}}',
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'meta_template_id' => null,
            'twilio_template_sid' => null,
        ]);

        $this->assertTrue(TemplateEditContract::canEditContent($unidentified, WhatsAppProviderTypeEnum::WABA->value));
        $this->assertFalse(TemplateEditContract::canEditContent($unidentified, WhatsAppProviderTypeEnum::TWILIO->value));
    }

    #[Test]
    public function blueprint_templates_stay_editable_regardless_of_status_and_provider(): void
    {
        $blueprint = new WhatsAppTemplate([
            'gym_id' => null,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'body' => 'Hi {{1}}',
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'meta_template_id' => null,
            'twilio_template_sid' => 'HX123456',
        ]);

        $this->assertTrue(TemplateEditContract::canEditContent($blueprint, WhatsAppProviderTypeEnum::TWILIO->value));
        $this->assertTrue(TemplateEditContract::canEditCategory($blueprint, WhatsAppProviderTypeEnum::TWILIO->value));
        $this->assertNull(TemplateEditContract::readOnlyHint($blueprint));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function metaTemplate(WhatsAppTemplateStatusEnum $status, array $attributes = []): WhatsAppTemplate
    {
        $template = new WhatsAppTemplate(array_merge([
            'gym_id' => 1,
            'name' => 'payment_reminder',
            'display_name' => 'Original Display Name',
            'body' => 'Original body',
            'category' => 'utility',
            'status' => $status,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE,
            'header_text' => null,
            'footer' => null,
            'variable_placeholder' => [
                'header' => [],
                'body' => ['1' => ['source' => 'member.name', 'example' => 'John']],
            ],
            'variables' => [['name' => 'member_name', 'format' => 'text', 'example' => 'John']],
            'variable_count' => 1,
        ], $attributes));
        $template->meta_template_id = 'meta-template-123';
        $template->twilio_template_sid = null;

        return $template;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function twilioTemplate(WhatsAppTemplateStatusEnum $status, array $attributes = []): WhatsAppTemplate
    {
        $template = $this->metaTemplate($status, $attributes);
        $template->meta_template_id = null;
        $template->twilio_template_sid = 'HX123456';

        return $template;
    }
}
