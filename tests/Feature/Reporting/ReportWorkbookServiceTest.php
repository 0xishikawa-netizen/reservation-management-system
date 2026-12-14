<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Reporting\Excel\MonthlyReportWorkbook;
use App\Domain\Reporting\Excel\ReportWorkbookService;
use App\Enums\Accounting\CheckoutStatus;
use App\Enums\Accounting\CheckoutTenderStatus;
use App\Enums\Reporting\SalesBasis;
use App\Models\Checkout;
use App\Models\CheckoutLine;
use App\Models\CheckoutTender;
use App\Models\DailyBusinessNote;
use App\Models\PaymentMethod;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\ReadsMonthlyWorkbook;
use Tests\TestCase;

final class ReportWorkbookServiceTest extends TestCase
{
    use ReadsMonthlyWorkbook;
    use RefreshDatabase;

    public function test_workbook_lists_actual_values_and_leaves_future_days_blank(): void
    {
        $cash = PaymentMethod::factory()->create(['code' => 'cash', 'name' => '現金']);
        $this->checkout('2026-09-10', $cash, 1100);
        $this->checkout('2026-09-20', $cash, 2200);
        DailyBusinessNote::query()->create([
            'business_date' => '2026-09-10',
            'business_condition' => "午前は静か\n夕方に集中",
            'reflection' => '=1+1',
        ]);
        DailyBusinessNote::query()->create(['business_date' => '2026-09-20', 'business_condition' => '未来日の記録']);

        $export = app(ReportWorkbookService::class)->build(2026, 9, asOfDate: '2026-09-15');
        $book = $export['workbook'];

        $this->assertSame(MonthlyReportWorkbook::SHEETS, $book->getSheetNames());
        $this->assertSame('monthly-report-2026-09.xlsx', $export['filename']);
        $this->assertSame([], $export['warnings']);
        $this->assertSame(1100, $this->dailyValue($book, '2026-09-10', '現金(施術等)'));
        $this->assertSame(1000, $this->dailyValue($book, '2026-09-10', '税抜売上'));
        $this->assertSame(0, $this->dailyValue($book, '2026-09-10', '現金(物販)'));
        $this->assertNull($this->dailyValue($book, '2026-09-20', '税抜売上'));

        $notes = $book->getSheetByName('日報');
        $this->assertSame("午前は静か\n夕方に集中", $notes->getCell('C11')->getValue());
        $this->assertNull($notes->getCell('C21')->getValue());

        $saved = tempnam(sys_get_temp_dir(), 'app-report-');
        try {
            $writer = new Xlsx($book);
            $writer->setPreCalculateFormulas(false);
            $writer->save($saved);
            $reloaded = IOFactory::load($saved);
            $formulaLike = $reloaded->getSheetByName('日報')->getCell('D11');
            $this->assertFalse($formulaLike->isFormula());
            $this->assertSame('=1+1', (string) $formulaLike->getValue());
            $reloaded->disconnectWorksheets();
        } finally {
            unlink($saved);
            $book->disconnectWorksheets();
        }
    }

    public function test_every_month_length_has_one_row_per_day_and_a_total(): void
    {
        foreach ([[2026, 2, 28], [2028, 2, 29], [2026, 9, 30], [2026, 10, 31]] as [$year, $month, $days]) {
            $export = app(ReportWorkbookService::class)->build($year, $month,
                asOfDate: sprintf('%04d-%02d-15', $year, $month));
            $daily = $export['workbook']->getSheetByName('日別');
            $this->assertSame($days + 2, $daily->getHighestDataRow());
            $this->assertSame('合計', $daily->getCell('A'.($days + 2))->getValue());
            $export['workbook']->disconnectWorksheets();
        }
    }

    public function test_every_payment_method_gets_its_own_columns(): void
    {
        $other = PaymentMethod::factory()->create(['code' => 'voucher', 'name' => '商品券']);
        $this->checkout('2026-09-10', $other, 1100);

        $export = app(ReportWorkbookService::class)->build(2026, 9, asOfDate: '2026-09-15');

        $this->assertSame([], $export['warnings']);
        $this->assertSame(1100, $this->dailyValue($export['workbook'], '2026-09-10', '商品券(施術等)'));
        $export['workbook']->disconnectWorksheets();
    }

    public function test_treatment_date_basis_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(ReportWorkbookService::class)->build(2026, 9, SalesBasis::TreatmentDate, '2026-09-15');
    }

    private function checkout(string $date, PaymentMethod $method, int $gross): void
    {
        $tax = intdiv($gross * 1000, 11000);
        $visit = Visit::factory()->create(['business_date' => $date, 'status' => 'completed',
            'visit_sequence' => 1, 'future_reservation_exists_at_checkout' => false]);
        $checkout = Checkout::factory()->create(['visit_id' => $visit->id, 'status' => CheckoutStatus::Draft,
            'subtotal_amount' => $gross - $tax, 'tax_amount' => $tax, 'total_amount' => $gross]);
        CheckoutLine::factory()->create(['checkout_id' => $checkout->id, 'unit_amount' => $gross,
            'net_amount' => $gross - $tax, 'tax_amount' => $tax, 'gross_amount' => $gross,
            'tax_category_code_snapshot' => 'rate_1000', 'tax_category_name_snapshot' => '10%税', 'tax_rate_bps' => 1000]);
        CheckoutTender::factory()->create(['checkout_id' => $checkout->id, 'payment_method_id' => $method->id,
            'amount' => $gross, 'status' => CheckoutTenderStatus::Received,
            'received_at' => $date.' 01:00:00']);
        $checkout->update(['status' => CheckoutStatus::Finalized, 'finalized_at' => $date.' 01:00:00']);
    }
}
