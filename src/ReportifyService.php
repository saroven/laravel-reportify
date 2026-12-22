<?php

declare(strict_types=1);

namespace Saroven\Reportify;

use Throwable;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Excel as ExcelType;
use Saroven\Reportify\Contracts\Exporter;
use Saroven\Reportify\Exporters\ExcelExporter;
use Saroven\Reportify\Exporters\PdfExporter;
use Saroven\Reportify\Exporters\TxtExporter;
use Saroven\Reportify\Exporters\ZipExporter;
use Saroven\Reportify\Support\ExportOptions;

class ReportifyService
{
    private int|string $authUser;
    private mixed $authUserInfo;
    private ?string $defaultExportId;
    private int $chunkSize;
    private bool $hideNoDataException;
    private string $disk;
    private ?Throwable $lastError = null;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(array $data = [], string|int|null $user = null)
    {
        $this->disk = (string) config('reportify.storage_disk', 'public');
        $this->forUser($user ?? auth()->guard()->id() ?? 0);

        $this->defaultExportId = isset($data['export_id']) ? (string) $data['export_id'] : null;
        $this->chunkSize = max(1, (int) ($data['data_chunk_size'] ?? config('reportify.chunk_size', 2000)));
        $this->hideNoDataException = (bool) ($data['no_data_exception_disabled'] ?? false);
    }

    public function getLastError(): ?Throwable
    {
        return $this->lastError;
    }

    /**
     * Explicitly bind the user context for footer attribution (e.g. when using the Facade).
     */
    public function forUser(int|string|null $user): static
    {
        $this->authUser = $user ?? 0;
        $userModel = config('auth.providers.users.model', '\App\Models\User');
        $this->authUserInfo = ($this->authUser && class_exists($userModel))
            ? $userModel::find($this->authUser)
            : null;

        return $this;
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function exportExcel(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        return $this->runExport(
            new ExcelExporter(ExcelType::XLSX, 'xlsx'),
            'Excel',
            $request,
            $response,
            $context,
            $title,
            $view,
            $additionalData,
        );
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function exportExcelZip(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        return $this->prepareZip('excel', $request, $response, $context, $title, $view, $additionalData);
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function exportCsv(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        return $this->runExport(
            new ExcelExporter(ExcelType::CSV, 'csv'),
            'CSV',
            $request,
            $response,
            $context,
            $title,
            $view,
            $additionalData,
        );
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function exportCsvZip(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        return $this->prepareZip('csv', $request, $response, $context, $title, $view, $additionalData);
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function exportTxt(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        return $this->runExport(
            new TxtExporter(),
            'TXT',
            $request,
            $response,
            $context,
            $title,
            $view,
            $additionalData,
        );
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function exportTxtZip(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        return $this->prepareZip('txt', $request, $response, $context, $title, $view, $additionalData);
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function exportPdf(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        return $this->runExport(
            new PdfExporter($this->authUserInfo),
            'PDF',
            $request,
            $response,
            $context,
            $title,
            $view,
            $additionalData,
        );
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function exportPdfZip(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        return $this->prepareZip('pdf', $request, $response, $context, $title, $view, $additionalData);
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function exportPdfChunk(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        $this->lastError = null;

        try {
            $this->makeDirectory($context);
            [$response, $options] = $this->resolveEnvelope($response, $additionalData);

            return (new PdfExporter($this->authUserInfo))->exportChunked(
                $request,
                $response,
                $context,
                $title,
                $view,
                $options,
                $this->disk,
                $this->resolveUniqueHash($options),
                $this->chunkSize,
                $this->hideNoDataException,
            );
        } catch (Throwable $e) {
            $this->lastError = $e;
            Log::error('Reportify PDF Chunk Export Error: ' . $e->getMessage(), ['exception' => $e]);
            return null;
        }
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function streamPdf(
        array $request,
        Collection|array $response,
        string $title,
        string $type,
        string $view,
        ExportOptions|array $additionalData = []
    ): Response {
        $this->lastError = null;

        try {
            [$response, $options] = $this->resolveEnvelope($response, $additionalData);

            return (new PdfExporter($this->authUserInfo))->stream(
                $request,
                $response,
                $title,
                $view,
                $options,
                $this->resolveUniqueHash($options),
            );
        } catch (Throwable $e) {
            $this->lastError = $e;
            Log::error('Reportify PDF Stream Error: ' . $e->getMessage(), ['exception' => $e]);
            abort(500, 'PDF could not be generated: ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     * @param ExportOptions|array<string, mixed> $additionalData
     */
    public function prepareZip(
        string $type,
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view = null,
        ExportOptions|array $additionalData = []
    ): ?string {
        $this->lastError = null;

        try {
            $exporter = $this->resolveExporter($type);
            $this->makeDirectory($context);
            [$response, $options] = $this->resolveEnvelope($response, $additionalData);

            return (new ZipExporter())->export(
                $exporter,
                $type,
                $request,
                $response,
                $context,
                $title,
                $view,
                $options,
                $this->disk,
                $this->resolveUniqueHash($options),
                $this->chunkSize,
                $this->hideNoDataException,
            );
        } catch (Throwable $e) {
            $this->lastError = $e;
            Log::error('Reportify ZIP Export Error: ' . $e->getMessage(), ['exception' => $e]);
            return null;
        }
    }

    public function determineHeaderMargin(string $headerHtml, ?int $headerMargin = null): int
    {
        return (new PdfExporter($this->authUserInfo))->determineHeaderMargin($headerHtml, $headerMargin);
    }

    private function runExport(
        Exporter $exporter,
        string $label,
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view,
        ExportOptions|array $additionalData,
    ): ?string {
        $this->lastError = null;

        try {
            [$response, $options] = $this->resolveEnvelope($response, $additionalData);
            $this->makeDirectory($context);

            return $exporter->export(
                $request,
                $response,
                $context,
                $title,
                $view,
                $options,
                $this->disk,
                $this->resolveUniqueHash($options),
            );
        } catch (Throwable $e) {
            $this->lastError = $e;
            Log::error("Reportify {$label} Export Error: " . $e->getMessage(), ['exception' => $e]);
            return null;
        }
    }

    private function resolveUniqueHash(ExportOptions $options): string
    {
        return $options->exportId
            ?? $this->defaultExportId
            ?? (now()->format('Ymd-His-u') . '-' . strtolower(str()->random(6)));
    }

    private function resolveExporter(string $type): Exporter
    {
        return match ($type) {
            'pdf'   => new PdfExporter($this->authUserInfo),
            'excel' => new ExcelExporter(ExcelType::XLSX, 'xlsx'),
            'csv'   => new ExcelExporter(ExcelType::CSV, 'csv'),
            'txt'   => new TxtExporter(),
            default => throw new \InvalidArgumentException("Unsupported ZIP export type: {$type}"),
        };
    }

    /**
     * @param ExportOptions|array<string, mixed> $additionalData
     * @return array{mixed, ExportOptions}
     */
    private function resolveEnvelope(mixed $response, ExportOptions|array $additionalData): array
    {
        $baseArray = $additionalData instanceof ExportOptions ? $additionalData->toArray() : $additionalData;
        [$data, $merged] = $this->getModifiedResponse($response, $baseArray);

        return [$data, ExportOptions::fromArray($merged)];
    }

    private function getModifiedResponse(mixed $response, array $additionalData): array
    {
        if (is_array($response) && array_key_exists('_data', $response)) {
            $data = $response['_data'];
            if (!empty($response['_additionalData'] ?? [])) {
                $additionalData = array_merge($additionalData, $response['_additionalData']);
            }
        } else {
            $data = $response;
        }

        return [$data, $additionalData];
    }

    private function makeDirectory(string $context): void
    {
        if (!Storage::disk($this->disk)->exists($context)) {
            Storage::disk($this->disk)->makeDirectory($context);
        }
    }
}
