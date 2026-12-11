<?php

namespace Tests\Unit;

use App\Services\InvoiceCalculator;
use App\Support\AmountInWords;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class InvoiceMathTest extends TestCase
{
    private function line(array $overrides = []): array
    {
        return array_merge(['quantity' => 1, 'rate' => '1000', 'discount_percent' => 0, 'tax_preference' => 'taxable', 'tax_rate' => 18], $overrides);
    }

    public function test_intra_state_splits_gst_into_equal_cgst_and_sgst()
    {
        $r = (new InvoiceCalculator)->calculate([$this->line(['quantity' => 2, 'rate' => '1250.50'])], false, true, false);

        $this->assertSame('2501.00', $r['subtotal']);
        $this->assertSame('225.09', $r['cgst_total']);
        $this->assertSame('225.09', $r['sgst_total']);
        $this->assertSame('0.00', $r['igst_total']);
        $this->assertSame('2951.18', $r['total']);
    }

    public function test_inter_state_charges_igst_and_applies_discount()
    {
        $r = (new InvoiceCalculator)->calculate([$this->line(['quantity' => 3, 'rate' => '100', 'discount_percent' => 10, 'tax_rate' => 5])], true, true, false);

        $this->assertSame('270.00', $r['subtotal']);
        $this->assertSame('13.50', $r['igst_total']);
        $this->assertSame('283.50', $r['total']);
    }

    public function test_round_off_and_untaxed_lines()
    {
        $r = (new InvoiceCalculator)->calculate([
            $this->line(['rate' => '99.40']),
            $this->line(['rate' => '50', 'tax_preference' => 'exempt']),
        ], false, true, true);

        // 99.40 + 50 + CGST 8.95 + SGST 8.95 = 167.30 → 167.00
        $this->assertSame('149.40', $r['subtotal']);
        $this->assertSame('-0.30', $r['round_off']);
        $this->assertSame('167.00', $r['total']);
        $this->assertSame('0.00', $r['lines'][1]['tax_rate']);
    }

    public function test_company_without_gstin_charges_no_tax()
    {
        $r = (new InvoiceCalculator)->calculate([$this->line()], false, false, false);

        $this->assertSame('1000.00', $r['total']);
        $this->assertSame('0.00', $r['cgst_total']);
    }

    public function test_amount_in_words_uses_lakh_and_crore()
    {
        $this->assertSame('Indian Rupee Seventy-Six Thousand Seven Hundred Only', AmountInWords::rupees('76700'));
        $this->assertSame(
            'Indian Rupee One Crore Twenty-Three Lakh Forty-Five Thousand Six Hundred Seventy-Eight and Fifty Paise Only',
            AmountInWords::rupees('12345678.50'),
        );
        $this->assertSame('Indian Rupee Zero Only', AmountInWords::rupees(0));
    }

    public function test_money_uses_indian_digit_grouping()
    {
        $this->assertSame('₹1,58,709.00', Money::inr('158709'));
        $this->assertSame('₹1,23,45,678.50', Money::inr(12345678.5));
        $this->assertSame('₹999.00', Money::inr(999));
    }
}
