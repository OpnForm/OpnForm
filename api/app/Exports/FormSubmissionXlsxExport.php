<?php

namespace App\Exports;

use avadim\FastExcelWriter\Excel;
use avadim\FastExcelWriter\Sheet;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Files\LocalTemporaryFile;
use Maatwebsite\Excel\Files\TemporaryFileFactory;
use RuntimeException;
use Throwable;

class FormSubmissionXlsxExport
{
    public const string CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public function write(iterable $rows): LocalTemporaryFile
    {
        $file = app(TemporaryFileFactory::class)->makeLocal(fileExtension: 'xlsx');
        $scratch = $file->getLocalPath() . '-scratch';

        try {
            if (!chmod($file->getLocalPath(), 0600) || !mkdir($scratch, 0700)) {
                throw new RuntimeException('Unable to prepare private Excel export storage');
            }

            try {
                $this->writeWorkbook($file->getLocalPath(), $scratch, $rows);
            } finally {
                File::deleteDirectory($scratch);
            }
        } catch (Throwable $exception) {
            $file->delete();

            throw $exception;
        }

        return $file;
    }

    private function writeWorkbook(string $path, string $scratch, iterable $rows): void
    {
        $workbook = new Excel(['temp_dir' => $scratch, 'auto_convert_number' => false, 'shared_string' => false]);
        try {
            $this->writeRows($workbook, $rows);

            // The writer recreates its target. Keep it private until the finished archive is ready.
            $archive = $scratch.'/export.xlsx';
            if (!$workbook->save($archive) || !chmod($archive, 0600) || !rename($archive, $path)) {
                throw new RuntimeException('Unable to write Excel export');
            }
        } finally {
            // Close buffered sheet data before the private directory is removed.
            $workbook->getWriter()->removeFiles();
        }
    }

    private function writeRows(Excel $workbook, iterable $rows): void
    {
        $sheet = $workbook->makeSheet();
        $columns = null;
        $rowCount = 0;

        foreach ($rows as $row) {
            if ($columns === null) {
                $columns = array_keys($row);
                if (count($columns) > 16_384) {
                    throw ValidationException::withMessages([
                        'format' => 'This export has more columns than Excel can hold. Choose CSV to export all columns.',
                    ]);
                }
            }

            if ($rowCount === 1_048_576) {
                $sheet = $workbook->makeSheet();
                $rowCount = 0;
            }
            if ($rowCount === 0) {
                $this->writeRow($sheet, FormSubmissionExport::cleanColumnNames($columns));
                $rowCount++;
            }

            $this->writeRow($sheet, array_map(fn (int|string $column): mixed => $row[$column] ?? null, $columns));
            $rowCount++;
        }
    }

    private function writeRow(Sheet $sheet, array $values): void
    {
        $styles = [];
        foreach ($values as $index => $value) {
            if ($value !== null && !is_scalar($value)) {
                throw new RuntimeException('Invalid Excel cell value');
            }
            if (!is_string($value) || $value === '') {
                continue;
            }

            if (mb_strlen($value, 'UTF-8') > 32_767) {
                throw ValidationException::withMessages([
                    'format' => 'A cell exceeds Excel’s 32,767 character limit. Choose CSV to export the full text.',
                ]);
            }

            if (preg_match('/[\x{FFFE}\x{FFFF}]/u', $value)) {
                throw ValidationException::withMessages([
                    'format' => 'A cell contains a character that Excel cannot store. Choose CSV to preserve the original text.',
                ]);
            }

            // Escape formulas once. Literal backslashes must bypass the writer's unescaping.
            if ($value[0] === '=') {
                $values[$index] = '\\'.$value;
            } elseif ($value[0] === '\\') {
                $styles[$index] = ['format' => '@text'];
            }
        }

        $sheet->writeRow($values, cellStyles: $styles);
    }
}
