<?php

declare(strict_types=1);

namespace App\Pdf;

final class PdfResult
{
    public function __construct(
        public readonly string $content,
        public readonly int $pageCount,
        public readonly bool $embeddedJapaneseFont,
    ) {
    }
}
