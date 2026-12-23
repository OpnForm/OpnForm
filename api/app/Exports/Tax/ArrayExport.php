<?php

namespace App\Exports\Tax;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

class ArrayExport implements FromArray, WithHeadings, WithStrictNullComparison
{
    use Exportable;

    private readonly array $headingsList;

    public function __construct(public array $data)
    {
        $headings = [];

        foreach ($this->data as $row) {
            foreach (array_keys($row) as $key) {
                $headings[$key] = true;
            }
        }

        $this->headingsList = array_keys($headings);
    }

    public function array(): array
    {
        return array_map(function (array $row): array {
            $normalized = [];
            foreach ($this->headingsList as $heading) {
                $normalized[$heading] = $row[$heading] ?? null;
            }

            return $normalized;
        }, $this->data);
    }

    public function headings(): array
    {
        return $this->headingsList;
    }
}
