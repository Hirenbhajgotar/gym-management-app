<?php

declare(strict_types=1);

namespace Tests\Unit\Services\WhatsApp;

use App\Enums\WhatsAppTemplateHeaderTypeEnum;
use App\Enums\WhatsAppTemplateStatusEnum;
use App\Models\WhatsAppTemplate;
use App\Services\WhatsApp\TemplateEditContract;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TemplateEditContractHeaderTest extends TestCase
{
    #[Test]
    public function locked_templates_restore_header_fields_from_the_stored_record(): void
    {
        $template = new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'body' => 'Hi {{1}}',
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::PENDING,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT,
            'header_text' => 'Original header {{1}}',
        ]);

        $data = TemplateEditContract::enforceEditConstraints($template, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::IMAGE->value,
            'header_text' => 'Tampered header',
        ]);

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT, $data['header_type']);
        $this->assertSame('Original header {{1}}', $data['header_text']);
    }

    #[Test]
    public function draft_templates_allow_header_edits(): void
    {
        $template = new WhatsAppTemplate([
            'gym_id' => 1,
            'name' => 'payment_reminder',
            'display_name' => 'Payment Reminder',
            'body' => 'Hi {{1}}',
            'category' => 'utility',
            'status' => WhatsAppTemplateStatusEnum::DRAFT,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE,
            'header_text' => null,
        ]);

        $data = TemplateEditContract::enforceEditConstraints($template, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Updated header',
        ]);

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT->value, $data['header_type']);
        $this->assertSame('Updated header', $data['header_text']);
    }

    #[Test]
    public function blueprint_templates_allow_header_edits(): void
    {
        $blueprint = new WhatsAppTemplate([
            'gym_id' => null,
            'name' => 'payment_reminder',
            'status' => WhatsAppTemplateStatusEnum::APPROVED,
            'header_type' => WhatsAppTemplateHeaderTypeEnum::NONE,
        ]);

        $data = TemplateEditContract::enforceEditConstraints($blueprint, [
            'header_type' => WhatsAppTemplateHeaderTypeEnum::TEXT->value,
            'header_text' => 'Blueprint header',
        ]);

        $this->assertSame(WhatsAppTemplateHeaderTypeEnum::TEXT->value, $data['header_type']);
        $this->assertSame('Blueprint header', $data['header_text']);
    }
}
