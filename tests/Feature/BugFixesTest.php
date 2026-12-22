<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Saroven\Reportify\Contracts\Reportable;
use Saroven\Reportify\Events\ExportCompleted;
use Saroven\Reportify\Events\ExportFailed;
use Saroven\Reportify\Events\ExportStarted;
use Saroven\Reportify\Exporters\PdfExporter;
use Saroven\Reportify\Exports\ArrayExport;
use Saroven\Reportify\Facades\Reportify;
use Saroven\Reportify\Jobs\ProcessReportJob;
use Saroven\Reportify\PDF\PdfEngine;
use Saroven\Reportify\ReportifyService;
use Saroven\Reportify\Support\ExportOptions;
use Saroven\Reportify\Traits\HasReportify;

enum SampleStatus: string
{
    case Active = 'active';
}

it('dispatches ExportFailed when a sync export throws via HasReportify', function () {
    config(['queue.default' => 'sync']);
    Event::fake([ExportStarted::class, ExportFailed::class]);

    $controller = new class implements Reportable {
        use HasReportify;

        public function getExportData(array $payload, string $exportType, int|string|null $userId = null): mixed
        {
            return [];
        }
    };

    $request = Request::create('/export', 'GET', ['export' => 'txt']);
    app()->instance('request', $request);

    expect(fn () => $controller->exportReport($request, 'Empty Sync Report', exportId: 'sync-fail-1'))
        ->toThrow(Exception::class, 'No data found');

    Event::assertDispatched(ExportStarted::class, fn ($e) => $e->exportId === 'sync-fail-1');
    Event::assertDispatched(ExportFailed::class, fn ($e) => $e->exportId === 'sync-fail-1');
});

it('supports Reportable object instances and passes userId in HasReportify::streamReport', function () {
    $capturedUserId = null;

    $provider = new class($capturedUserId) implements Reportable {
        public function __construct(private mixed &$capturedUserId) {}

        public function getExportData(array $payload, string $exportType, int|string|null $userId = null): mixed
        {
            $this->capturedUserId = $userId;

            return [['id' => 1]];
        }
    };

    $controller = new class {
        use HasReportify;
    };

    $request = Request::create('/export', 'GET', ['export' => 'pdfStream']);
    $response = $controller->streamReport($request, 'Stream Test', 'reportify::empty-pdf', [], $provider);

    expect($response->getStatusCode())->toBe(200)
        ->and($capturedUserId)->toBeNull();
});

it('does not dispatch ExportCompleted when exporter fails even with no_data_exception_disabled', function () {
    Event::fake([ExportStarted::class, ExportCompleted::class]);
    Storage::fake('public');

    $provider = new class implements Reportable {
        public function getExportData(array $payload, string $exportType, int|string|null $userId = null): mixed
        {
            return [['id' => 1]];
        }
    };

    $job = new ProcessReportJob(
        requestData: ['export' => 'pdf'],
        type: 'pdf',
        title: 'Broken View',
        view: 'reportify::non-existent-view-xyz',
        additionalData: ['no_data_exception_disabled' => true],
        dataProvider: $provider,
        exportId: 'fail-view-1'
    );

    expect(fn () => $job->handle())->toThrow(Exception::class);

    Event::assertNotDispatched(ExportCompleted::class);
});

it('does not dispatch ExportStarted when export format is unknown', function () {
    Event::fake([ExportStarted::class]);

    $job = new ProcessReportJob(
        requestData: ['export' => 'unknownFormat'],
        type: 'unknown',
        title: 'Unknown',
        exportId: 'unknown-1'
    );

    expect(fn () => $job->handle())->toThrow(Exception::class, 'Unknown export format');
    Event::assertNotDispatched(ExportStarted::class);
});

it('throws InvalidArgumentException when ProcessReportJob receives a non-Reportable class string', function () {
    $job = new ProcessReportJob(
        requestData: ['export' => 'txt'],
        type: 'txt',
        title: 'Invalid Provider',
        dataProvider: stdClass::class,
        exportId: 'invalid-provider-1'
    );

    expect(fn () => $job->handle())->toThrow(InvalidArgumentException::class, 'must implement');
});

it('generates distinct filenames across consecutive Reportify facade calls', function () {
    Storage::fake('public');
    config(['reportify.storage_disk' => 'public']);

    $path1 = Reportify::exportTxt([], [['a' => 1]], 'exports', 'Report');
    $path2 = Reportify::exportTxt([], [['a' => 2]], 'exports', 'Report');

    expect($path1)->not->toBeNull()
        ->and($path2)->not->toBeNull()
        ->and($path1)->not->toBe($path2);
});

it('clamps non-positive chunk_size to 1 in ReportifyService', function () {
    Storage::fake('public');
    config(['reportify.storage_disk' => 'public', 'reportify.chunk_size' => 0]);

    $service = new ReportifyService(['export_id' => 'clamp-1', 'data_chunk_size' => -5]);
    $zipPath = $service->prepareZip('txt', [], [['id' => 1], ['id' => 2]], 'exports', 'Clamped');

    expect($zipPath)->toBe('exports/clamped-clamp-1.zip');
    Storage::disk('public')->assertExists($zipPath);
});

it('respects custom $disk in PdfEngine::export and PdfExporter::export', function () {
    Storage::fake('public');
    Storage::fake('custom');
    config(['reportify.storage_disk' => 'public']);

    $exporter = new PdfExporter();
    $path = $exporter->export([], [['id' => 1]], 'exports', 'Custom Disk', null, new ExportOptions(), 'custom', 'disk-1');

    Storage::disk('custom')->assertExists($path);
    Storage::disk('public')->assertMissing($path);
});

it('throws LogicException when setPaper is called after loadHeader on PdfEngine', function () {
    $engine = new PdfEngine();
    $engine->loadHeader('reportify::pdf-header', ['header_html' => '<b>Hi</b>']);

    expect(fn () => $engine->setPaper('A4', 'L'))->toThrow(LogicException::class);
});

it('handles falsy scalar first elements and BackedEnum/DateTimeInterface in ArrayExport', function () {
    $scalarExport = new ArrayExport([0, 1, 2]);
    expect($scalarExport->headings())->toBe(['Value']);

    $date = new DateTimeImmutable('2026-05-01 10:00:00');
    $rowExport = new ArrayExport([
        ['status' => SampleStatus::Active, 'created_at' => $date],
    ]);

    expect($rowExport->array())->toBe([
        ['status' => 'active', 'created_at' => '2026-05-01 10:00:00'],
    ]);
});

it('returns empty string for empty dataset and normalizes enums/dates in TxtExporter', function () {
    Storage::fake('public');
    config(['reportify.storage_disk' => 'public']);

    $service = new ReportifyService(['export_id' => 'txt-empty']);
    $emptyPath = $service->exportTxt([], [], 'exports', 'Empty');
    expect(Storage::disk('public')->get($emptyPath))->toBe('');

    $date = new DateTimeImmutable('2026-05-01 10:00:00');
    $dataPath = (new ReportifyService(['export_id' => 'txt-norm']))->exportTxt([], [
        ['status' => SampleStatus::Active, 'created_at' => $date],
    ], 'exports', 'Norm');

    expect(Storage::disk('public')->get($dataPath))
        ->toBe("status | created_at\nactive | 2026-05-01 10:00:00\n");
});

it('does not mark buttons disabled when disabled is explicitly false in Blade components', function () {
    $bootstrap = $this->blade('<x-reportify-buttons :excel="[\'url\' => \'#\', \'disabled\' => false]" :pdf="[\'url\' => \'#\', \'disabled\' => false]" />');
    $bootstrap->assertDontSee('disabled-link');

    config(['reportify.ui_framework' => 'tailwind']);
    $tailwind = $this->blade('<x-reportify-buttons :excel="[\'url\' => \'#\', \'disabled\' => false]" :pdf="[\'url\' => \'#\', \'disabled\' => false]" />');
    $tailwind->assertDontSee('pointer-events-none');
});
