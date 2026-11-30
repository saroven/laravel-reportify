<?php

declare(strict_types=1);

namespace Saroven\Reportify\Support;

class ExportOptions
{
    /**
     * @param array<string, mixed> $extra
     */
    public function __construct(
        public readonly ?string $filename = null,
        public readonly string $paperSize = 'A4',
        public readonly string $orientation = 'P',
        public readonly bool $hidePdfHeader = false,
        public readonly bool $hidePdfFooter = false,
        public readonly string $headerHtml = '',
        public readonly ?int $headerMargin = null,
        public readonly int $additionalHeaderMargin = 0,
        public readonly bool $hidePageNumber = false,
        public readonly bool $hidePrintDate = false,
        public readonly bool $hidePrintBy = false,
        public readonly bool $hidePoweredBy = false,
        public readonly bool $hideVersionNumber = false,
        public readonly string $additionalFooter = '',
        public readonly string $separator = ' | ',
        public readonly string $extension = 'txt',
        public readonly bool $noDataExceptionDisabled = false,
        public readonly ?string $exportId = null,
        public readonly array $extra = [],
    ) {}

    /**
     * Build an ExportOptions instance from a legacy associative array.
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $knownKeys = [
            'filename',
            'paper_size',
            'paperSize',
            'orientation',
            'hidePdfHeader',
            'hidePdfFooter',
            'headerHtml',
            'headerMargin',
            'additionalHeaderMargin',
            'hidePageNumber',
            'hidePrintDate',
            'hidePrintBy',
            'hidePoweredBy',
            'hideVersionNumber',
            'additionalFooter',
            'separator',
            'extension',
            'no_data_exception_disabled',
            'noDataExceptionDisabled',
            'export_id',
            'exportId',
        ];

        $extra = array_diff_key($data, array_flip($knownKeys));

        return new self(
            filename: isset($data['filename']) ? (string) $data['filename'] : null,
            paperSize: (string) ($data['paper_size'] ?? $data['paperSize'] ?? config('reportify.mpdf.default_paper_size', 'A4')),
            orientation: (string) ($data['orientation'] ?? config('reportify.mpdf.default_orientation', 'P')),
            hidePdfHeader: (bool) ($data['hidePdfHeader'] ?? false),
            hidePdfFooter: (bool) ($data['hidePdfFooter'] ?? false),
            headerHtml: (string) ($data['headerHtml'] ?? ''),
            headerMargin: isset($data['headerMargin']) ? (int) $data['headerMargin'] : null,
            additionalHeaderMargin: (int) ($data['additionalHeaderMargin'] ?? 0),
            hidePageNumber: (bool) ($data['hidePageNumber'] ?? false),
            hidePrintDate: (bool) ($data['hidePrintDate'] ?? false),
            hidePrintBy: (bool) ($data['hidePrintBy'] ?? false),
            hidePoweredBy: (bool) ($data['hidePoweredBy'] ?? false),
            hideVersionNumber: (bool) ($data['hideVersionNumber'] ?? false),
            additionalFooter: (string) ($data['additionalFooter'] ?? ''),
            separator: (string) ($data['separator'] ?? ' | '),
            extension: (string) ($data['extension'] ?? 'txt'),
            noDataExceptionDisabled: (bool) ($data['no_data_exception_disabled'] ?? $data['noDataExceptionDisabled'] ?? false),
            exportId: isset($data['export_id']) || isset($data['exportId'])
                ? (string) ($data['export_id'] ?? $data['exportId'])
                : null,
            extra: $extra,
        );
    }

    /**
     * Return a new ExportOptions instance with the given array overrides applied.
     *
     * @param array<string, mixed> $overrides
     */
    public function merge(array $overrides): self
    {
        return self::fromArray(array_merge($this->toArray(), $overrides));
    }

    /**
     * Convert back to the legacy associative array shape expected by Blade views.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $array = $this->extra;

        if ($this->filename !== null) {
            $array['filename'] = $this->filename;
        }
        if ($this->headerMargin !== null) {
            $array['headerMargin'] = $this->headerMargin;
        }
        if ($this->exportId !== null) {
            $array['export_id'] = $this->exportId;
        }

        return array_merge($array, [
            'paper_size'                 => $this->paperSize,
            'orientation'                => $this->orientation,
            'hidePdfHeader'              => $this->hidePdfHeader,
            'hidePdfFooter'              => $this->hidePdfFooter,
            'headerHtml'                 => $this->headerHtml,
            'additionalHeaderMargin'     => $this->additionalHeaderMargin,
            'hidePageNumber'             => $this->hidePageNumber,
            'hidePrintDate'              => $this->hidePrintDate,
            'hidePrintBy'                => $this->hidePrintBy,
            'hidePoweredBy'              => $this->hidePoweredBy,
            'hideVersionNumber'          => $this->hideVersionNumber,
            'additionalFooter'           => $this->additionalFooter,
            'separator'                  => $this->separator,
            'extension'                  => $this->extension,
            'no_data_exception_disabled' => $this->noDataExceptionDisabled,
        ]);
    }
}
