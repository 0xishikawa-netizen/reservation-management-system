<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Excel;

use App\Domain\Reporting\DailyBusinessNoteService;
use App\Domain\Reporting\MonthlyReportService;
use App\Domain\Reporting\StaffUtilizationService;
use App\Enums\Reporting\SalesBasis;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

final class ReportWorkbookService
{
    public function __construct(
        private readonly MonthlyReportService $monthly,
        private readonly StaffUtilizationService $staff,
        private readonly DailyBusinessNoteService $notes,
        private readonly MonthlyReportWorkbook $layout,
    ) {}

    /** @return array{workbook:Spreadsheet,filename:string,as_of_date:string,warnings:list<string>} */
    public function build(int $year, int $month, SalesBasis|string $basis = SalesBasis::PaymentDate, ?string $asOfDate = null): array
    {
        if (($basis instanceof SalesBasis ? $basis : SalesBasis::tryFrom($basis)) !== SalesBasis::PaymentDate) {
            // 支払方法ごとの内訳は決済日でしか分けられない。
            throw new \InvalidArgumentException('Excel 出力は決済日基準のみ対応します。施術日基準は管理画面の集計を使用してください。');
        }
        $report = $this->monthly->forMonth($year, $month, $basis, $asOfDate);
        $staff = $this->staff->forMonth($year, $month, asOfDate: $report->asOfDate);

        $warnings = [];
        foreach ($report->actualTotals['payment_category_totals'] as $method) {
            if ($method['unallocated_amount'] !== 0) {
                $warnings[] = 'unallocated tender: '.$method['code'].' ('.$method['unallocated_amount'].'円)';
            }
        }

        return [
            'workbook' => $this->layout->create($report, $staff, $this->notes->forMonth($year, $month)),
            'filename' => sprintf((string) config('report_export.download_filename_pattern'), $year, $month),
            'as_of_date' => $report->asOfDate,
            'warnings' => $warnings,
        ];
    }
}
