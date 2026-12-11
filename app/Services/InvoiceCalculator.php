<?php

namespace App\Services;

/**
 * GST maths for invoice lines. Works in paise (integers) so totals never drift by a paisa.
 *
 * - Line taxable value = quantity × rate, less the line discount.
 * - Inter-state: IGST = taxable × rate.
 * - Intra-state: CGST = SGST = taxable × rate / 2, each rounded, so CGST and SGST always match.
 * - The grand total is optionally rounded to the nearest rupee, the difference shown as "round off".
 *
 * resources/js/lib/invoice-math.ts mirrors this for the live preview; the server result is what is saved.
 */
class InvoiceCalculator
{
    /**
     * @param  array<int, array{quantity: float|string, rate: float|string, discount_percent?: float|string|null, tax_preference: string, tax_rate: float|string}>  $lines
     */
    public function calculate(array $lines, bool $interState, bool $chargesTax, bool $roundOff): array
    {
        $out = [];
        $sum = ['subtotal' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];

        foreach ($lines as $line) {
            $ratePaise = (int) round(((float) $line['rate']) * 100);
            $discount = (float) ($line['discount_percent'] ?? 0);
            $taxable = (int) round(((float) $line['quantity']) * $ratePaise * (100 - $discount) / 100);

            $percent = $chargesTax && $line['tax_preference'] === 'taxable' ? (float) $line['tax_rate'] : 0.0;
            $igst = $cgst = $sgst = 0;
            if ($interState) {
                $igst = (int) round($taxable * $percent / 100);
            } else {
                $cgst = $sgst = (int) round($taxable * $percent / 200);
            }

            $sum['subtotal'] += $taxable;
            $sum['cgst'] += $cgst;
            $sum['sgst'] += $sgst;
            $sum['igst'] += $igst;

            $out[] = array_merge($line, [
                'tax_rate' => $this->money($percent * 100),
                'taxable_amount' => $this->money($taxable),
                'cgst_amount' => $this->money($cgst),
                'sgst_amount' => $this->money($sgst),
                'igst_amount' => $this->money($igst),
            ]);
        }

        $beforeRounding = $sum['subtotal'] + $sum['cgst'] + $sum['sgst'] + $sum['igst'];
        $total = $roundOff ? (int) (round($beforeRounding / 100) * 100) : $beforeRounding;

        return [
            'lines' => $out,
            'subtotal' => $this->money($sum['subtotal']),
            'cgst_total' => $this->money($sum['cgst']),
            'sgst_total' => $this->money($sum['sgst']),
            'igst_total' => $this->money($sum['igst']),
            'round_off' => $this->money($total - $beforeRounding),
            'total' => $this->money($total),
        ];
    }

    /**
     * GST inside a single expense amount. When the amount includes tax, the taxable value is
     * amount × 100 / (100 + rate); otherwise tax is added on top. Same rounding as invoice lines.
     *
     * @return array{taxable_amount: string, cgst_amount: string, sgst_amount: string, igst_amount: string, total: string}
     */
    public function expense(float|string $amount, float|string $percent, bool $includesTax, bool $interState): array
    {
        $amountPaise = (int) round(((float) $amount) * 100);
        $percent = (float) $percent;
        $taxable = $includesTax ? (int) round($amountPaise * 100 / (100 + $percent)) : $amountPaise;

        if ($interState) {
            $igst = $includesTax ? $amountPaise - $taxable : (int) round($taxable * $percent / 100);
            $cgst = $sgst = 0;
        } else {
            $igst = 0;
            $cgst = $sgst = (int) round($taxable * $percent / 200);
            if ($includesTax) {
                // Keep the total exactly as entered: any odd paisa goes back into the taxable value.
                $taxable = $amountPaise - $cgst - $sgst;
            }
        }

        return [
            'taxable_amount' => $this->money($taxable),
            'cgst_amount' => $this->money($cgst),
            'sgst_amount' => $this->money($sgst),
            'igst_amount' => $this->money($igst),
            'total' => $this->money($taxable + $cgst + $sgst + $igst),
        ];
    }

    private function money(int|float $paise): string
    {
        return number_format($paise / 100, 2, '.', '');
    }
}
