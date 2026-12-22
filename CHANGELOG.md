# Changelog

All notable changes to `laravel-reportify` will be documented in this file.

## [1.2.2] - 2026-12-22

### Fixed
- Dispatched `ExportFailed` when synchronous exports fail via `HasReportify::exportReport()`, and added support for `Reportable` object instances and `$userId` forwarding in `HasReportify::streamReport()`.
- Validated export formats before dispatching `ExportStarted` in `ProcessReportJob`, rejected non-`Reportable` class strings, and rethrew captured `ReportifyService` errors so `ExportCompleted` is never dispatched on failure.
- Generated per-export unique hashes in `ReportifyService` to prevent filename collisions on reused Facade instances, and clamped `chunk_size` to a minimum of `1`.
- Passed `$disk` to `PdfEngine::export()`, applied PCRE limits in `PdfEngine::setPaper()`, and guarded `setPaper()` after `loadHeader()` / `loadFooter()`.
- Scoped temporary PDF/ZIP chunk directories by `fileUniqueHash`, staged chunks in local temp directories for remote Flysystem disk compatibility, and threw an exception when `ZipArchive::open()` fails.
- Fixed `ArrayExport::headings()` for falsy scalar first elements, normalized `BackedEnum` / `DateTimeInterface` / `Stringable` values in `ArrayExport` and `TxtExporter`, and avoided trailing newlines on empty TXT exports.
- Fixed `disabled => false` handling in Bootstrap and Tailwind `<x-reportify-buttons />` views, honored `hidePoweredBy` and `hideVersionNumber` in `pdf-footer.blade.php`, and guarded `options` in `reportify.js` / `scripts.blade.php`.

## [1.2.1] - 2026-11-30

### Added
- Static analysis configuration (`phpstan.neon` at level 5) with `phpstan/phpstan` in `require-dev` and CI.
- PHP 8.5 support by widening `maatwebsite/excel` to `^3.1|^4.0` and adding PHP `8.5` (`prefer-stable`) to the CI matrix.

### Fixed
- Resolved PHPStan level 5 type and dead-branch errors in `ReportifyService`, `ProcessReportJob`, and `PdfExporter`.

## [1.2.0] - 2026-11-30

### Added
- `Saroven\Reportify\Support\ExportOptions` DTO for type-safe per-report configuration (`fromArray()`, `merge()`, `toArray()`).
- `ReportifyService::forUser(int|string|null $user)` for explicit user context when resolving via facade or container.
- Strategy exporter architecture (`Saroven\Reportify\Contracts\Exporter`, `ExcelExporter`, `PdfExporter`, `TxtExporter`, `ZipExporter`).
- Tailwind CSS preset for `<x-reportify-buttons />` via `ui-framework="tailwind"` or `REPORTIFY_UI_FRAMEWORK=tailwind`.
- `REPORTIFY_EXPORT_DIRECTORY` and `REPORTIFY_UI_FRAMEWORK` environment configuration options.
- End-to-end integration test suite (`tests/Feature/ExportFormatsTest.php`) and `ExportOptions` unit tests.

### Fixed
- Prevented `prepareZip()` from mutating caller `$additionalData` across chunk iterations and failing when no chunk files exist on disk.
- Ensured temporary PDF chunks are cleaned up in a `finally` block on merge failure.
- Wrapped `streamPdf()` in `try/catch` to log errors and abort with HTTP 500 on rendering failures.
- Prevented `<table` double-counting in `determineHeaderMargin()`.
- Replaced dynamic method dispatch in `ProcessReportJob` with an exhaustive `match` on `ExportFormat` and broadened `isEmptyResponse()` for `Countable` types.
- Restored original PCRE limits immediately after `Mpdf` instantiation and lowered default limits to `1_000_000`.
- Removed hardcoded inline Popper positioning and fixed `aria-expanded="false"` on the Bootstrap export dropdown.

### Changed
- Removed `composer.lock` from version control, aligned `orchestra/testbench` constraints (`^7.0|^8.0|^9.0|^10.0|^11.0`), and added `prefer-lowest` to the CI matrix.

## [1.1.0]

### Fixed
- Preserved footer on chunked PDFs, accurate queued export message, and TXT headings.
