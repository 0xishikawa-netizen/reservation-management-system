<?php

declare(strict_types=1);

namespace Tests\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** 月次レポートの Excel を、列の位置ではなく見出しと日付で読む。 */
trait ReadsMonthlyWorkbook
{
    private function dailyValue(Spreadsheet $book, string $date, string $header): mixed
    {
        $sheet = $book->getSheetByName('日別');
        $column = array_search($header, $this->headerLabels($sheet), true);
        $this->assertNotFalse($column, $header.' の列がありません。');

        for ($row = 2; $row <= $sheet->getHighestRow(); $row++) {
            if ($sheet->getCell('A'.$row)->getValue() === $date) {
                return $sheet->getCell(Coordinate::stringFromColumnIndex($column + 1).$row)->getValue();
            }
        }

        $this->fail($date.' の行がありません。');
    }

    /** @return list<mixed> */
    private function headerLabels(Worksheet $sheet): array
    {
        return $sheet->rangeToArray('A1:'.$sheet->getHighestColumn(1).'1', null, false, false)[0];
    }
}
