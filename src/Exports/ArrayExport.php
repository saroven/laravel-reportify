<?php

declare(strict_types=1);

namespace Saroven\Reportify\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ArrayExport implements FromArray, WithHeadings
{
    private array $items;

    public function __construct(mixed $data = [])
    {
        if (is_object($data) && method_exists($data, 'toArray')) {
            $data = $data->toArray();
        }

        $this->items = (array) $data;
    }

    public function array(): array
    {
        return collect($this->items)
            ->map(function (mixed $row): array {
                if (is_object($row)) {
                    $row = method_exists($row, 'toArray') ? $row->toArray() : (array) $row;
                }
                if (!is_array($row)) {
                    return [(string) $this->normalizeValue($row)];
                }
                return collect($row)
                    ->map(fn (mixed $value): mixed => $this->normalizeValue($value))
                    ->reject(fn (mixed $value): bool => is_array($value) || is_object($value))
                    ->all();
            })
            ->all();
    }

    public function headings(): array
    {
        $firstKey = array_key_first($this->items);
        if ($firstKey === null) {
            return [];
        }

        $first = $this->items[$firstKey];

        if (is_object($first)) {
            $first = method_exists($first, 'toArray') ? $first->toArray() : (array) $first;
        }

        if (!is_array($first)) {
            return ['Value'];
        }

        return collect($first)
            ->map(fn (mixed $value): mixed => $this->normalizeValue($value))
            ->reject(fn (mixed $value): bool => is_array($value) || is_object($value))
            ->keys()
            ->all();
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
