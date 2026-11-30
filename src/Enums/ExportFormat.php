<?php

declare(strict_types=1);

namespace Saroven\Reportify\Enums;

enum ExportFormat: string
{
    case PDF = 'pdf';
    case PDF_STREAM = 'pdfStream';
    case PDF_CHUNK = 'pdfChunk';
    case PDF_ZIP = 'pdfZip';
    case EXCEL = 'excel';
    case EXCEL_ZIP = 'excelZip';
    case CSV = 'csv';
    case CSV_ZIP = 'csvZip';
    case TXT = 'txt';
    case TXT_ZIP = 'txtZip';

    public function isZip(): bool
    {
        return match ($this) {
            self::PDF_ZIP, self::EXCEL_ZIP, self::CSV_ZIP, self::TXT_ZIP => true,
            default => false,
        };
    }

    public function isPdf(): bool
    {
        return match ($this) {
            self::PDF, self::PDF_STREAM, self::PDF_CHUNK, self::PDF_ZIP => true,
            default => false,
        };
    }
}
