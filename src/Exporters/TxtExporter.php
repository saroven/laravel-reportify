<?php

declare(strict_types=1);

namespace Saroven\Reportify\Exporters;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Saroven\Reportify\Contracts\Exporter;
use Saroven\Reportify\Support\ExportOptions;

class TxtExporter implements Exporter
{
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
        $ext = $options->extension === 'none' ? '' : ".{$options->extension}";
        $fileName = ($options->filename ?? (str()->slug($title) . '-' . $fileUniqueHash)) . $ext;
        $filePath = "{$context}/{$fileName}";
        $additionalData = $options->toArray();

        if ($view) {
            $txtData = strip_tags(view($view, compact('response', 'request', 'additionalData'))->render());
        } else {
            $separator = $options->separator;
            $rows = collect($response)->map(function (mixed $data): mixed {
                if (is_object($data)) {
                    $data = method_exists($data, 'toArray') ? $data->toArray() : (array) $data;
                }

                if (!is_array($data)) {
                    return (string) $this->normalizeValue($data);
                }

                return collect($data)
                    ->map(fn (mixed $v): mixed => $this->normalizeValue($v))
                    ->reject(fn (mixed $v): bool => is_array($v) || is_object($v))
                    ->all();
            });

            $lines = $rows->map(fn (mixed $row): string => is_array($row) ? implode($separator, $row) : $row);

            $firstRow = $rows->first();
            if (is_array($firstRow) && !array_is_list($firstRow)) {
                $lines->prepend(implode($separator, array_keys($firstRow)));
            }

            $txtData = $lines->isEmpty() ? '' : ($lines->implode("\n") . "\n");
        }

        Storage::disk($disk)->put($filePath, $txtData);

        return $filePath;
    }

    private function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if ($value instanceof \Stringable) {
            return (string) $value;
        }

        return $value;
    }
}
