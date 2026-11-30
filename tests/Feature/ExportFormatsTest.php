<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use Saroven\Reportify\Contracts\Reportable;
use Saroven\Reportify\Events\ExportCompleted;
use Saroven\Reportify\Events\ExportFailed;
use Saroven\Reportify\Events\ExportStarted;
use Saroven\Reportify\Exports\ArrayExport;
use Saroven\Reportify\Exports\ViewExport;
use Saroven\Reportify\Jobs\ProcessReportJob;
use Saroven\Reportify\ReportifyService;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Storage::fake('public');
    config(['reportify.storage_disk' => 'public']);
});

it('stores an xlsx file using ArrayExport when no view is provided', function () {
    Excel::fake();

    $service = new ReportifyService(['export_id' => 'test-123']);
    $path = $service->exportExcel([], [['id' => 1, 'name' => 'Alice']], 'exports', 'Users Report');

    expect($path)->toBe('exports/users-report-test-123.xlsx');
    Excel::assertStored('exports/users-report-test-123.xlsx', 'public', function ($export) {
        return $export instanceof ArrayExport;
    });
});

it('stores a csv file using ViewExport when a view is provided', function () {
    Excel::fake();

    $service = new ReportifyService();
    $path = $service->exportCsv([], [['id' => 1]], 'exports', 'Users', 'reportify::empty-pdf', ['filename' => 'custom-users']);

    expect($path)->toBe('exports/custom-users.csv');
    Excel::assertStored('exports/custom-users.csv', 'public', function ($export) {
        return $export instanceof ViewExport;
    });
});

it('unwraps _data and _additionalData envelope on export', function () {
    Excel::fake();

    $service = new ReportifyService();
    $path = $service->exportExcel([], [
        '_data' => [['id' => 1]],
        '_additionalData' => ['filename' => 'from-envelope'],
    ], 'exports', 'Ignored Title');

    expect($path)->toBe('exports/from-envelope.xlsx');
    Excel::assertStored('exports/from-envelope.xlsx', 'public');
});

it('creates a zip archive with chunked txt files and cleans up temporary chunks', function () {
    config(['reportify.chunk_size' => 2]);

    $rows = collect(range(1, 5))->map(fn (int $i) => ['id' => $i, 'name' => "User {$i}"]);
    $additionalData = ['filename' => 'chunked-users'];

    $service = new ReportifyService();
    $zipPath = $service->prepareZip('txt', [], $rows, 'exports', 'Users', null, $additionalData);

    expect($zipPath)->toBe('exports/chunked-users.zip')
        ->and($additionalData)->toBe(['filename' => 'chunked-users']);

    Storage::disk('public')->assertExists($zipPath);
    expect(Storage::disk('public')->files('exports/chunks'))->toBeEmpty();

    $zip = new ZipArchive();
    expect($zip->open(Storage::disk('public')->path($zipPath)))->toBeTrue();
    expect($zip->numFiles)->toBe(3);
    $zip->close();
});

it('returns null from prepareZip for unsupported format types', function () {
    $service = new ReportifyService();
    $result = $service->prepareZip('xml', [], [['id' => 1]], 'exports', 'Test');

    expect($result)->toBeNull();
});

it('exports a valid pdf file to storage', function () {
    $service = new ReportifyService(['export_id' => 'pdf-1']);
    $path = $service->exportPdf([], [['id' => 1]], 'exports', 'Monthly Report');

    expect($path)->toBe('exports/monthly-report-pdf-1.pdf');
    Storage::disk('public')->assertExists($path);

    $content = Storage::disk('public')->get($path);
    expect(str_starts_with($content, '%PDF-'))->toBeTrue();
});

it('streams a valid pdf response with inline content-disposition', function () {
    $service = new ReportifyService();
    $response = $service->streamPdf([], [['id' => 1]], 'Stream Report', 'pdfStream', 'reportify::empty-pdf', [
        'filename' => 'inline-doc',
    ]);

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename="inline-doc.pdf"')
        ->and(str_starts_with($response->getContent(), '%PDF-'))->toBeTrue();
});

it('aborts with 500 when streamPdf fails to render an invalid view', function () {
    $service = new ReportifyService();

    expect(fn () => $service->streamPdf([], [['id' => 1]], 'Bad', 'pdfStream', 'reportify::non-existent-view'))
        ->toThrow(HttpException::class);
});

it('executes ProcessReportJob end-to-end and dispatches ExportStarted and ExportCompleted', function () {
    Event::fake([ExportStarted::class, ExportCompleted::class]);

    $provider = new class implements Reportable {
        public function getExportData(array $payload, string $exportType, int|string|null $userId = null): mixed
        {
            return [['id' => 1, 'name' => 'Alice']];
        }
    };

    $job = new ProcessReportJob(
        requestData: ['export' => 'txt'],
        type: 'users',
        title: 'Users Export',
        dataProvider: $provider,
        exportId: 'job-uuid-001'
    );

    $job->handle();

    Event::assertDispatched(ExportStarted::class, fn ($e) => $e->exportId === 'job-uuid-001');
    Event::assertDispatched(ExportCompleted::class, function ($e) {
        return $e->exportId === 'job-uuid-001'
            && Storage::disk('public')->exists($e->filePath);
    });
});

it('dispatches ExportFailed when ProcessReportJob::failed is invoked', function () {
    Event::fake([ExportFailed::class]);

    $job = new ProcessReportJob(
        requestData: ['export' => 'txt'],
        type: 'users',
        title: 'Users Export',
        exportId: 'job-uuid-fail'
    );

    $job->failed(new RuntimeException('Disk full'));

    Event::assertDispatched(ExportFailed::class, function ($e) {
        return $e->exportId === 'job-uuid-fail'
            && $e->errorMessage === 'Disk full';
    });
});
