<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Excel;

use App\Domain\Reporting\MonthlyBusinessSummary;
use App\Models\DailyBusinessNote;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * 月次レポートの Excel を組み立てる。集計値を並べるだけで、ここでは業務計算をしない。
 *
 * - 支払方法と分析区分の列は、登録されているマスタから作る
 * - 値がない(未来の日・不明)セルは、0 ではなく空欄にする
 * - 文字列は文字列型で書き込み、「=」で始まる入力が数式として実行されないようにする
 */
final class MonthlyReportWorkbook
{
    public const SHEETS = ['サマリ', '日別', 'スタッフ稼働', '日報'];

    private const AMOUNT_FORMAT = '#,##0';

    private const RATE_FORMAT = '0.0%';

    /**
     * @param  array<string,mixed>  $staff
     * @param  array<string,DailyBusinessNote>  $notes
     */
    public function create(MonthlyBusinessSummary $monthly, array $staff, array $notes): Spreadsheet
    {
        $book = new Spreadsheet;
        $book->removeSheetByIndex(0);
        foreach (self::SHEETS as $name) {
            $book->addSheet(new Worksheet($book, $name));
        }
        $this->summary($book->getSheetByName('サマリ'), $monthly);
        $this->daily($book->getSheetByName('日別'), $monthly);
        $this->staff($book->getSheetByName('スタッフ稼働'), $staff);
        $this->notes($book->getSheetByName('日報'), $monthly, $notes);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function summary(Worksheet $sheet, MonthlyBusinessSummary $monthly): void
    {
        $totals = $monthly->actualTotals;
        $row = 1;
        $this->row($sheet, $row++, ['対象月', $monthly->monthKey]);
        $this->row($sheet, $row++, ['基準日', $monthly->asOfDate]);
        $row++;

        $this->header($sheet, $row++, ['指標', '値']);
        foreach ([
            ['税抜売上', $totals['net_sales']],
            ['税込売上', $totals['gross_sales']],
            ['売上目標', $monthly->target],
            ['目標達成率', $monthly->progress['achievement_rate'], self::RATE_FORMAT],
            ['来店数', $totals['visit_count'], '0'],
            ['ロング', $totals['long_visit_count'], '0'],
            ['次回予約率', $monthly->actualRatios['future_reservation_rate']->value, self::RATE_FORMAT],
            ['初診', $totals['first_visit_count'], '0'],
            ['初診予約率', $monthly->actualRatios['first_visit_reservation_rate']->value, self::RATE_FORMAT],
        ] as $metric) {
            $this->row($sheet, $row++, [$metric[0], $metric[1]], [1 => $metric[2] ?? self::AMOUNT_FORMAT]);
        }
        $row++;

        $this->header($sheet, $row++, ['支払方法', '施術等', '物販', '配分なし']);
        foreach ($totals['payment_category_totals'] as $method) {
            $this->row($sheet, $row++, [
                $this->methodName($method), $method['treatment_amount'], $method['retail_amount'], $method['unallocated_amount'],
            ], [1 => self::AMOUNT_FORMAT, 2 => self::AMOUNT_FORMAT, 3 => self::AMOUNT_FORMAT]);
        }
        $row++;

        $this->header($sheet, $row++, ['税区分', '税抜', '税額', '税込']);
        foreach ($totals['tax_totals'] as $tax) {
            $this->row($sheet, $row++, [
                $tax['tax_category_name'] ?? $tax['tax_category_code'] ?? '不明',
                $tax['net_amount'], $tax['tax_amount'], $tax['gross_amount'],
            ], [1 => self::AMOUNT_FORMAT, 2 => self::AMOUNT_FORMAT, 3 => self::AMOUNT_FORMAT]);
        }
        $this->widths($sheet, 4, 18);
    }

    private function daily(Worksheet $sheet, MonthlyBusinessSummary $monthly): void
    {
        $methods = $monthly->actualTotals['payment_category_totals'];
        $categories = array_keys($monthly->actualTotals['analysis_category_visit_counts'] ?? []);
        $headers = ['日付', '曜日'];
        foreach ($methods as $method) {
            $headers[] = $this->methodName($method).'(施術等)';
        }
        $headers[] = '施術等 税抜';
        foreach ($methods as $method) {
            $headers[] = $this->methodName($method).'(物販)';
        }
        array_push($headers, '物販 税抜', '税抜売上', '来店', 'ロング', '予約人数', '初診', '初診予約');
        foreach ($categories as $category) {
            $headers[] = '区分 '.$category;
        }
        $this->header($sheet, 1, $headers);

        $row = 2;
        foreach ($monthly->dailyRows as $day) {
            $actual = ! $day['is_future'];
            $this->row($sheet, $row++, [
                $day['business_date'], $day['weekday'],
                ...($actual ? $this->dayValues($day, $methods, $categories) : []),
            ], $this->amountFormats(count($headers)));
        }
        $this->row($sheet, $row, ['合計', null, ...$this->dayValues($monthly->actualTotals, $methods, $categories)],
            $this->amountFormats(count($headers)));
        $sheet->getStyle('A'.$row.':'.Coordinate::stringFromColumnIndex(count($headers)).$row)->getFont()->setBold(true);
        $sheet->freezePane('C2');
        $this->widths($sheet, count($headers), 14);
    }

    /**
     * @param  array<string,mixed>  $source  1 日分、または月合計
     * @param  list<array<string,mixed>>  $methods
     * @param  list<int|string>  $categories
     * @return list<int|float|null>
     */
    private function dayValues(array $source, array $methods, array $categories): array
    {
        $payments = array_column($source['payment_category_totals'] ?? [], null, 'code');
        $values = [];
        foreach ($methods as $method) {
            $values[] = $payments[$method['code']]['treatment_amount'] ?? 0;
        }
        $values[] = $source['sales_split']['treatment']['net'];
        foreach ($methods as $method) {
            $values[] = $payments[$method['code']]['retail_amount'] ?? 0;
        }

        return [
            ...$values,
            $source['sales_split']['retail']['net'],
            $source['net_sales'],
            $source['visit_count'],
            $source['long_visit_count'],
            // 不明な来店が含まれる日は、件数を 0 とみなさない。
            $source['future_reservation_unknown_count'] > 0 ? null : $source['future_reservation_count'],
            $source['first_visit_count'],
            $source['first_visit_reservation_unknown_count'] > 0 ? null : $source['first_visit_reservation_count'],
            ...array_map(static fn (int|string $category): int => $source['analysis_category_visit_counts'][$category] ?? 0, $categories),
        ];
    }

    /** @param array<string,mixed> $staff */
    private function staff(Worksheet $sheet, array $staff): void
    {
        $columns = [
            ['スタッフ', 'staff_name', null], ['雇用区分', 'employment_type_name', null],
            ['稼働分', 'occupied_minutes', '0'], ['来店数', 'patient_count', '0'], ['勤務分', 'working_minutes', '0'],
            ['次回予約', 'future_reservation_count', '0'], ['指名', 'nomination_count', '0'],
            ['次回予約率', 'reservation_rate', self::RATE_FORMAT], ['指名率', 'nomination_rate', self::RATE_FORMAT],
            ['稼働率', 'legacy_utilization_rate', self::RATE_FORMAT],
        ];
        $names = array_column($staff['staff'], 'name', 'id');
        $formats = [];
        foreach ($columns as $index => [, , $format]) {
            if ($format !== null) {
                $formats[$index + 1] = $format;
            }
        }

        $row = 1;
        foreach (['日付' => 'daily_rows', '月合計' => 'monthly_rows'] as $label => $key) {
            $this->header($sheet, $row++, [$label, ...array_column($columns, 0)]);
            foreach ($staff[$key] as $entry) {
                $values = [$entry['business_date'] ?? $label];
                foreach ($columns as [, $field]) {
                    $values[] = $field === 'staff_name'
                        ? ($entry['staff_name'] ?? $names[$entry['staff_id']] ?? null)
                        : ($entry[$field] ?? null);
                }
                $this->row($sheet, $row++, $values, $formats);
            }
            $row++;
        }
        $this->widths($sheet, count($columns) + 1, 13);
    }

    /** @param array<string,DailyBusinessNote> $notes */
    private function notes(Worksheet $sheet, MonthlyBusinessSummary $monthly, array $notes): void
    {
        $this->header($sheet, 1, ['日付', '曜日', '営業の様子', '振り返り']);
        $row = 2;
        foreach ($monthly->dailyRows as $day) {
            $note = $day['is_future'] ? null : ($notes[$day['business_date']] ?? null);
            $this->row($sheet, $row++, [$day['business_date'], $day['weekday'], $note?->business_condition, $note?->reflection]);
        }
        $this->widths($sheet, 2, 12);
        foreach (['C', 'D'] as $column) {
            $sheet->getColumnDimension($column)->setWidth(48);
            $sheet->getStyle($column.'2:'.$column.$row)->getAlignment()->setWrapText(true);
        }
    }

    /** @param array<string,mixed> $method */
    private function methodName(array $method): string
    {
        return (string) ($method['name'] ?? $method['code']);
    }

    /** @return array<int,string> */
    private function amountFormats(int $columns): array
    {
        return array_fill(2, max(0, $columns - 2), self::AMOUNT_FORMAT);
    }

    /** @param list<string> $labels */
    private function header(Worksheet $sheet, int $row, array $labels): void
    {
        $this->row($sheet, $row, $labels);
        $sheet->getStyle('A'.$row.':'.Coordinate::stringFromColumnIndex(count($labels)).$row)->getFont()->setBold(true);
    }

    /**
     * @param  list<string|int|float|null>  $values
     * @param  array<int,string>  $formats  0 始まりの列番号 => 表示形式
     */
    private function row(Worksheet $sheet, int $row, array $values, array $formats = []): void
    {
        foreach ($values as $index => $value) {
            if ($value === null) {
                continue;
            }
            $cell = Coordinate::stringFromColumnIndex($index + 1).$row;
            $sheet->setCellValueExplicit($cell, $value, is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
            if (isset($formats[$index]) && ! is_string($value)) {
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode($formats[$index]);
            }
        }
    }

    private function widths(Worksheet $sheet, int $columns, int $width): void
    {
        for ($column = 1; $column <= $columns; $column++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setWidth($width);
        }
    }
}
