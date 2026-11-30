<?php

declare(strict_types=1);

namespace Saroven\Reportify\Exporters;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Excel as ExcelType;
use Maatwebsite\Excel\Facades\Excel;
use Saroven\Reportify\Contracts\Exporter;
use Saroven\Reportify\Exports\ArrayExport;
use Saroven\Reportify\Exports\ViewExport;
use Saroven\Reportify\Support\ExportOptions;

class ExcelExporter implements Exporter
{
    public function __construct(
        private readonly string $writerType = ExcelType::XLSX,
        private readonly string $extension = 'xlsx',
    ) {}

    public function export(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view,
        ExportOptions $options,
        string $disk,
        string $fileUniqueHash,
    ): string {
        $fileName = ($options->filename ?? (str()->slug($title) . '-' . $fileUniqueHash)) . '.' . $this->extension;
        $filePath = "{$context}/{$fileName}";

        $exportable = $view
            ? new ViewExport($view, $request, $response, $options->toArray())
            : new ArrayExport($response);

        Excel::store($exportable, $filePath, $disk, $this->writerType);

        return $filePath;
    }
}
