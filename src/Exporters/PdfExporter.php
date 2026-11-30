<?php

declare(strict_types=1);

namespace Saroven\Reportify\Exporters;

use Exception;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Saroven\Reportify\Contracts\Exporter;
use Saroven\Reportify\PDF\PdfEngine;
use Saroven\Reportify\Support\ExportOptions;

class PdfExporter implements Exporter
{
    public function __construct(
        private readonly mixed $authUserInfo = null,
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
        $fileName = ($options->filename ?? (str()->slug($title) . '-' . $fileUniqueHash)) . '.pdf';
        $resolvedView = $view ?? config('reportify.views.empty_pdf', 'reportify::empty-pdf');
        $additionalData = $options->toArray();

        $pdf = (new PdfEngine())
            ->setPaper($options->paperSize, $options->orientation)
            ->loadView($resolvedView, compact('response', 'request', 'additionalData'));

        [$headerMargin, $bottomMargin] = $this->applyHeaderFooter($pdf, $options);

        return $pdf->setPageMargins(5, 5, $headerMargin, $bottomMargin)->export($fileName, $context);
    }

    public function stream(
        array $request,
        Collection|array $response,
        string $title,
        string $view,
        ExportOptions $options,
        string $fileUniqueHash,
    ): Response {
        $fileName = ($options->filename ?? (str()->slug($title) . '-' . $fileUniqueHash)) . '.pdf';
        $additionalData = $options->toArray();

        $pdf = (new PdfEngine())
            ->setPaper($options->paperSize, $options->orientation)
            ->loadView($view, compact('response', 'request', 'additionalData'));

        [$headerMargin, $bottomMargin] = $this->applyHeaderFooter($pdf, $options);

        $content = $pdf->setPageMargins(5, 5, $headerMargin, $bottomMargin)->generateAsString();

        return response($content, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $fileName . '"',
        ]);
    }

    public function exportChunked(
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
    ): ?string {
        $customFileName = $options->filename;
        $fileName = ($customFileName ?? (str()->slug($title) . '-' . $fileUniqueHash)) . '.pdf';

        if (!Storage::disk($disk)->exists('exports/chunks')) {
            Storage::disk($disk)->makeDirectory('exports/chunks');
        }
        $chunkedFiles = [];
        $responseChunks = collect($response)->chunk($chunkSize);

        $chunkBaseOptions = $options->merge([
            'hidePrintDate'     => true,
            'hidePrintBy'       => true,
            'hidePoweredBy'     => true,
            'hidePageNumber'    => true,
            'hideVersionNumber' => true,
            'hidePdfFooter'     => true,
            'bottom_margin'     => 10,
        ]);

        foreach ($responseChunks as $index => $responseChunk) {
            $part = $index + 1;
            $overrides = [
                'showHeader'  => $index === 0,
                'firstLoop'   => $index === 0,
                'lastLoop'    => $index === $responseChunks->count() - 1,
                'chunkLastSl' => $index * $chunkSize,
            ];

            if ($customFileName) {
                $overrides['filename'] = str()->slug("{$customFileName} (Part {$part})") . '-' . $fileUniqueHash;
            }

            $chunkOptions = $chunkBaseOptions->merge($overrides);

            try {
                $chunkedFile = $this->export(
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
            throw new Exception('No chunked PDF files were generated.');
        }

        if (empty($chunkedFiles)) {
            $emptyView = config('reportify.views.empty_pdf', 'reportify::empty-pdf');
            $chunkedFiles[] = $this->export(
                $request,
                [],
                'exports/chunks',
                'Empty PDF',
                $emptyView,
                $chunkBaseOptions,
                $disk,
                $fileUniqueHash,
            );
        }

        $filePath = $this->mergePdfFiles($chunkedFiles, $context, $fileName, $options, $disk);

        if ($filePath !== null && !$options->hidePdfFooter) {
            $filePath = $this->modifyPdfFooter($context, $fileName, $options, $disk);
        }

        return $filePath;
    }

    /**
     * @return array{int, int} [$headerMargin, $bottomMargin]
     */
    public function applyHeaderFooter(PdfEngine $pdf, ExportOptions $options): array
    {
        $headerMargin = 5;
        if (!$options->hidePdfHeader) {
            $headerMargin = $options->headerMargin ?? $this->determineHeaderMargin($options->headerHtml);
            $headerMargin += $options->additionalHeaderMargin;
            $pdf->loadHeader(config('reportify.views.pdf_header', 'reportify::pdf-header'), [
                'header_html' => $options->headerHtml,
            ]);
        }

        $bottomMargin = 2;
        if (!$options->hidePdfFooter) {
            $bottomMargin = 15;
            $pdf->loadFooter(config('reportify.views.pdf_footer', 'reportify::pdf-footer'), [
                'hide_page_number'    => $options->hidePageNumber,
                'hide_print_date'     => $options->hidePrintDate,
                'hide_print_by'       => $options->hidePrintBy,
                'hide_powered_by'     => $options->hidePoweredBy,
                'hide_version_number' => $options->hideVersionNumber,
                'additional_footer'   => $options->additionalFooter,
                'authUserInfo'        => $this->authUserInfo,
            ]);
        }

        return [$headerMargin, $bottomMargin];
    }

    public function determineHeaderMargin(string $headerHtml, ?int $headerMargin = null): int
    {
        $headerMargin ??= (int) config('reportify.mpdf.default_header_margin', 28);

        if (empty(trim($headerHtml))) {
            return $headerMargin;
        }

        // Exclude <table since rows are already counted via <tr.
        $blockTags = [
            '<address', '<article', '<aside', '<blockquote', '<canvas', '<dd', '<div', '<dl', '<dt', '<fieldset', '<figcaption',
            '<figure', '<footer', '<form', '<h1', '<h2', '<h3', '<h4', '<h5', '<h6', '<header', '<hr', '<li', '<main', '<nav',
            '<noscript', '<ol', '<p', '<pre', '<section', '<tfoot', '<ul', '<video',
        ];

        $blockCount = 0;
        foreach ($blockTags as $tag) {
            $blockCount += substr_count(strtolower($headerHtml), $tag);
        }

        $rowCount = substr_count(strtolower($headerHtml), '<tr');
        $textLines = substr_count(strtolower($headerHtml), '<br') + 1;

        if ($blockCount === 0 && $rowCount === 0) {
            $textContent = strip_tags($headerHtml, '<br>');
            $textLines = (int) ceil(strlen($textContent) / 100);
        }

        $extraHeight = ($blockCount * 15) + ($rowCount * 15) + ($textLines * 15);
        $extraMargin = (int) ceil($extraHeight * 0.25);

        return $headerMargin + $extraMargin;
    }

    private function mergePdfFiles(array $files, string $context, string $fileName, ExportOptions $options, string $disk): ?string
    {
        try {
            $pdf = (new PdfEngine())->setPaper($options->paperSize, $options->orientation);
            $mPdf = $pdf->getInstance();

            foreach ($files as $file) {
                $fullPath = Storage::disk($disk)->path($file);
                $pageCount = $mPdf->setSourceFile($fullPath);

                for ($i = 1; $i <= $pageCount; $i++) {
                    $mPdf->AddPage();
                    $tplIdx = $mPdf->importPage($i);
                    $mPdf->useTemplate($tplIdx, 0, 0, null, null, true);
                }
            }

            $pdf->export($fileName, $context);

            return "{$context}/{$fileName}";
        } catch (Exception $e) {
            Log::error('Reportify PDF Merge Error: ' . $e->getMessage(), ['exception' => $e]);
            return null;
        } finally {
            Storage::disk($disk)->delete($files);
        }
    }

    private function modifyPdfFooter(string $context, string $fileName, ExportOptions $options, string $disk): ?string
    {
        try {
            $filePath = "{$context}/{$fileName}";
            $fullPath = Storage::disk($disk)->path($filePath);

            $headerMargin = 5;
            if (!$options->hidePdfHeader) {
                $headerMargin = $options->headerMargin ?? $this->determineHeaderMargin($options->headerHtml);
                $headerMargin += $options->additionalHeaderMargin;
            }

            $pdf = (new PdfEngine())
                ->setPaper($options->paperSize, $options->orientation)
                ->setPageMargins(5, 5, $headerMargin, 15);

            if (!method_exists($pdf->getInstance(), 'setSourceFile')) {
                return $filePath;
            }

            $pdf->loadFooter(config('reportify.views.pdf_footer', 'reportify::pdf-footer'), [
                'hide_page_number'    => $options->hidePageNumber,
                'hide_print_date'     => $options->hidePrintDate,
                'hide_print_by'       => $options->hidePrintBy,
                'hide_powered_by'     => $options->hidePoweredBy,
                'hide_version_number' => $options->hideVersionNumber,
                'additional_footer'   => $options->additionalFooter,
                'authUserInfo'        => $this->authUserInfo,
            ]);

            $pageCount = $pdf->getInstance()->setSourceFile($fullPath);

            for ($i = 1; $i <= $pageCount; $i++) {
                $pdf->getInstance()->AddPage();
                $tplIdx = $pdf->getInstance()->importPage($i);
                $pdf->getInstance()->useTemplate($tplIdx, 0, 0, null, null, true);
            }

            return $pdf->export($fileName, $context);
        } catch (Exception $e) {
            Log::warning('Reportify PDF Footer Modification Skipped: ' . $e->getMessage(), ['exception' => $e]);
            return "{$context}/{$fileName}";
        }
    }
}
