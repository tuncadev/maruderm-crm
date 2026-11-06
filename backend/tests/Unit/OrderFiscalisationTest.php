<?php

namespace Tests\Unit;

use App\CheckboxReceipts;
use App\OrderFiscalisation;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class OrderFiscalisationTest extends TestCase
{
    private function row(string $number, string $total, string $date, array $contact = [], string $currency = 'UAH'): array
    {
        return ['number' => $number, 'total' => $total, 'createdAt' => $date, 'currency' => $currency, 'contact' => $contact, 'fiscal' => null, 'fiscalCode' => null];
    }

    private function receipt(string $code, int $kopiykas, string $date, array $extra = []): array
    {
        return CheckboxReceipts::normalise(['type' => 'SELL', 'fiscal_code' => $code, 'total_sum' => $kopiykas, 'fiscal_date' => $date, ...$extra]);
    }

    public function test_normalise_keeps_sales_and_reads_order_numbers_and_contacts(): void
    {
        $this->assertNull(CheckboxReceipts::normalise(['type' => 'RETURN', 'total_sum' => 100, 'fiscal_date' => '2026-10-01T10:00:00+03:00']));
        $this->assertNull(CheckboxReceipts::normalise(['type' => 'SELL', 'is_test' => true, 'total_sum' => 100, 'fiscal_date' => '2026-10-01T10:00:00+03:00']));
        $receipt = $this->receipt('FC1', 125050, '2026-10-01T10:00:00+03:00', [
            'delivery' => ['email' => ' Buyer@Example.test ', 'phone' => '+380 (67) 123-45-67'],
            'goods' => [['good' => ['name' => 'Cream 50 ml Order №: 6611']]],
        ]);
        $this->assertSame(1250.5, $receipt['total']);
        $this->assertSame(['671234567'], $receipt['phones']);
        $this->assertSame(['buyer@example.test'], $receipt['emails']);
        $this->assertSame(['6611'], $receipt['orderNumbers']);
        $this->assertSame(['7001', '42'], CheckboxReceipts::orderNumbers(['7001', 'Замовлення #42']));
    }

    public function test_matches_by_number_then_contact_then_unique_total(): void
    {
        $from = CarbonImmutable::parse('2026-09-01T00:00:00+03:00');
        $rows = [
            $this->row('6611', '300.00', '2026-10-01T09:00:00+03:00'),
            $this->row('6612', '450.00', '2026-10-02T09:00:00+03:00', ['phone' => '0671234567']),
            $this->row('6613', '199.00', '2026-10-03T09:00:00+03:00'),
            $this->row('6614', '500.00', '2026-10-04T09:00:00+03:00'),
            $this->row('6615', '500.00', '2026-10-04T10:00:00+03:00'),
            $this->row('6616', '80.00', '2026-10-05T09:00:00+03:00'),
            $this->row('6617', '80.00', '2026-10-05T09:00:00+03:00', [], 'USD'),
            $this->row('5000', '80.00', '2026-08-01T09:00:00+03:00'),
        ];
        $receipts = [
            $this->receipt('A', 30000, '2026-10-01T12:00:00+03:00', ['goods' => [['good' => ['name' => 'Order №: 6611']]]]),
            $this->receipt('B', 45000, '2026-10-09T12:00:00+03:00', ['delivery' => ['phone' => '+380671234567']]),
            $this->receipt('C', 19900, '2026-10-04T12:00:00+03:00'),
            $this->receipt('D', 50000, '2026-10-05T12:00:00+03:00'),
        ];

        $result = array_column(OrderFiscalisation::match($rows, $receipts, $from), null, 'number');

        $this->assertSame(['probable', 'A'], [$result['6611']['fiscal'], $result['6611']['fiscalCode']]);
        $this->assertSame(['probable', 'B'], [$result['6612']['fiscal'], $result['6612']['fiscalCode']]);
        $this->assertSame(['probable', 'C'], [$result['6613']['fiscal'], $result['6613']['fiscalCode']]);
        $this->assertSame('none', $result['6614']['fiscal'], 'two orders share the total, so neither is guessed');
        $this->assertSame('none', $result['6615']['fiscal']);
        $this->assertSame('none', $result['6616']['fiscal']);
        $this->assertNull($result['6617']['fiscal'], 'other currencies are unknown');
        $this->assertNull($result['5000']['fiscal'], 'orders before the receipt window are unknown');
    }

    public function test_matches_a_late_receipt_by_total_and_shared_product_code(): void
    {
        $from = CarbonImmutable::parse('2026-09-01T00:00:00+03:00');
        $withSku = fn (string $number, string $total, string $date, string $sku): array => [...$this->row($number, $total, $date), 'products' => [['name' => 'Cream', 'sku' => $sku, 'quantity' => 1]]];
        $rows = [
            $withSku('7001', '615.00', '2026-10-20T09:00:00+03:00', '8682397030758'),
            $withSku('7002', '615.00', '2026-10-20T10:00:00+03:00', '8682397031403'),
            $withSku('7003', '460.00', '2026-09-10T09:00:00+03:00', '8682397032080'),
            $withSku('7004', '300.00', '2026-11-01T00:00:00+02:00', '8682397033469'),
        ];
        $good = fn (string $code): array => ['goods' => [['good' => ['name' => 'Крем', 'code' => $code]], ['good' => ['name' => 'Placeholder', 'code' => '1']]]];
        $receipts = [
            $this->receipt('SKU', 61500, '2026-10-27T12:00:00+03:00', $good('8682397030758')),
            $this->receipt('LATE', 46000, '2026-10-15T12:00:00+03:00', $good('8682397032080')),
            $this->receipt('NEW', 30000, '2026-11-08T12:00:00+02:00', $good('8682397033469')),
        ];

        $this->assertSame(['8682397030758'], $receipts[0]['codes'], 'one-digit placeholder codes are ignored');
        $result = array_column(OrderFiscalisation::match($rows, $receipts, $from), null, 'number');

        $this->assertSame([OrderFiscalisation::SKU_MATCH_STATUS, 'SKU'], [$result['7001']['fiscal'], $result['7001']['fiscalCode']], 'the shared product picks one of two same-total orders');
        $this->assertSame('2026-10-27T12:00:00+03:00', $result['7001']['fiscalDate']);
        $this->assertSame('none', $result['7002']['fiscal']);
        $this->assertSame('none', $result['7003']['fiscal'], 'a receipt more than 30 days after the order is not matched');
        $this->assertSame('none', $result['7004']['fiscal'], 'orders after the cut-off are left to automatic receipts');
    }

    public function test_an_order_number_shared_by_channels_is_never_assigned_to_the_first_row(): void
    {
        $from = CarbonImmutable::parse('2026-09-01T00:00:00Z');
        $row = $this->row('42', '100', '2026-10-20T10:00:00Z');
        $receipt = $this->receipt('FC', 10000, '2026-10-21T10:00:00Z', ['order_id' => '42']);
        $rows = OrderFiscalisation::match([$row, $row], [$receipt], $from);
        $this->assertSame(['none', 'none'], array_column($rows, 'fiscal'));
    }
}
