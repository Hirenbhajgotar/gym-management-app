<?php

declare(strict_types=1);

namespace App\DTOs\Reports;

/**
 * The bytes and metadata needed to deliver a generated report export.
 */
readonly class ReportExportPayload
{
    public function __construct(
        public string $content,
        public string $filename,
        public string $title,
    ) {}
}
