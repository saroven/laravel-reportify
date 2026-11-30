<?php

declare(strict_types=1);

namespace Saroven\Reportify\Contracts;

use Illuminate\Support\Collection;
use Saroven\Reportify\Support\ExportOptions;

interface Exporter
{
    /**
     * Export the given dataset to storage and return the relative file path.
     *
     * @param array<string, mixed> $request
     * @param Collection|array<mixed> $response
     */
    public function export(
        array $request,
        Collection|array $response,
        string $context,
        string $title,
        ?string $view,
        ExportOptions $options,
        string $disk,
        string $fileUniqueHash,
    ): string;
}
