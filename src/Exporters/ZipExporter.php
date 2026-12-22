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
        $chunkDir = rtrim((string) config('reportify.export_directory', 'exports'), '/') . '/chunks/' . $fileUniqueHash;

        if (!Storage::disk($disk)->exists($chunkDir)) {
            Storage::disk($disk)->makeDirectory($chunkDir);
        }

        $chunkedFiles = [];
        $responseChunks = collect($response)->chunk($chunkSize);
        $tempDir = sys_get_temp_dir() . '/reportify_zip_' . uniqid('', true);

        try {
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

                $chunkedFiles[] = $exporter->export(
                    $request,
                    $responseChunk,
                    $chunkDir,
                    "{$title} (Part {$part})",
                    $view,
                    $chunkOptions,
                    $disk,
                    $fileUniqueHash,
                );
            }

            if (!$hideNoDataException && empty($chunkedFiles)) {
                throw new Exception('No data found for ZIP package generation.');
            }

            if (empty($chunkedFiles)) {
                $emptyView = ($type === 'pdf') ? config('reportify.views.empty_pdf', 'reportify::empty-pdf') : null;
                $chunkedFiles[] = $exporter->export(
                    $request,
                    [],
                    $chunkDir,
                    'Empty ' . strtoupper($type),
                    $emptyView,
                    new ExportOptions(),
                    $disk,
                    $fileUniqueHash,
                );
            }

            @mkdir($tempDir, 0755, true);
            $localZipPath = "{$tempDir}/{$fileName}";

            $zip = new ZipArchive();
            $openResult = $zip->open($localZipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            if ($openResult !== true) {
                throw new Exception("ZIP archive could not be opened at '{$localZipPath}' (ZipArchive error code: {$openResult}).");
            }

            $addedCount = 0;
            foreach ($chunkedFiles as $file) {
                $content = Storage::disk($disk)->get($file);
                if ($content !== null) {
                    $localChunk = "{$tempDir}/" . basename($file);
                    file_put_contents($localChunk, $content);
                    $zip->addFile($localChunk, basename($file));
                    $addedCount++;
                }
            }
            $zip->close();

            if ($addedCount === 0) {
                throw new Exception('ZIP archive could not be built: no chunk files were found on disk.');
            }

            $targetPath = "{$context}/{$fileName}";
            $zipBytes = file_get_contents($localZipPath);
            if ($zipBytes === false) {
                throw new Exception("Failed to read generated ZIP archive from '{$localZipPath}'.");
            }

            Storage::disk($disk)->put($targetPath, $zipBytes);

            return $targetPath;
        } finally {
            if (is_dir($tempDir)) {
                foreach (scandir($tempDir) ?: [] as $item) {
                    if ($item !== '.' && $item !== '..') {
                        @unlink("{$tempDir}/{$item}");
                    }
                }
                @rmdir($tempDir);
            }
            if (!empty($chunkedFiles)) {
                Storage::disk($disk)->delete($chunkedFiles);
            }
            Storage::disk($disk)->deleteDirectory($chunkDir);
        }
    }
}
