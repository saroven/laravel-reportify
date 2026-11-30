<?php

declare(strict_types=1);

namespace Saroven\Reportify\Exporters;

use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Saroven\Reportify\Contracts\Exporter;
use Saroven\Reportify\Support\ExportOptions;
use ZipArchive;

class ZipExporter
{
    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     */
    public function export(
        Exporter $exporter,
        string $type,
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view,
        ExportOptions $options,
        string $disk,
        string $fileUniqueHash,
        int $chunkSize,
        bool $hideNoDataException,
    ): string {
        $customFileName = $options->filename;
        $fileName = ($customFileName ?? (str()->slug($title) . '-' . $fileUniqueHash)) . '.zip';

        if (!Storage::disk($disk)->exists('exports/chunks')) {
            Storage::disk($disk)->makeDirectory('exports/chunks');
        }

        $chunkedFiles = [];
        $responseChunks = collect($response)->chunk($chunkSize);

        foreach ($responseChunks as $index => $responseChunk) {
            $part = $index + 1;
            $overrides = [
                'firstLoop' => ($index === 0),
                'lastLoop'  => ($index === $responseChunks->count() - 1),
            ];

            if ($customFileName) {
                $overrides['filename'] = str()->slug("{$customFileName} (Part {$part})") . '-' . $fileUniqueHash;
            }

            $chunkOptions = $options->merge($overrides);

            try {
                $chunkedFile = $exporter->export(
                    $request,
                    $responseChunk,
                    'exports/chunks',
                    "{$title} (Part {$part})",
                    $view,
                    $chunkOptions,
                    $disk,
                    $fileUniqueHash,
                );
            } catch (Exception $e) {
                if (!empty($chunkedFiles)) {
                    Storage::disk($disk)->delete($chunkedFiles);
                }
                throw $e;
            }

            $chunkedFiles[] = $chunkedFile;
        }

        if (!$hideNoDataException && empty($chunkedFiles)) {
            throw new Exception('No data found for ZIP package generation.');
        }

        if (empty($chunkedFiles)) {
            $emptyView = ($type === 'pdf') ? config('reportify.views.empty_pdf', 'reportify::empty-pdf') : null;
            $chunkedFiles[] = $exporter->export(
                $request,
                [],
                'exports/chunks',
                'Empty ' . strtoupper($type),
                $emptyView,
                new ExportOptions(),
                $disk,
                $fileUniqueHash,
            );
        }

        $zip = new ZipArchive();
        $zipPath = Storage::disk($disk)->path("{$context}/{$fileName}");

        try {
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true) {
                $addedCount = 0;
                foreach ($chunkedFiles as $file) {
                    $absFile = Storage::disk($disk)->path($file);
                    if (File::exists($absFile)) {
                        $zip->addFile($absFile, basename($absFile));
                        $addedCount++;
                    }
                }
                $zip->close();

                if ($addedCount === 0) {
                    throw new Exception('ZIP archive could not be built: no chunk files were found on disk.');
                }
            }
        } finally {
            Storage::disk($disk)->delete($chunkedFiles);
        }

        return "{$context}/{$fileName}";
    }
}
