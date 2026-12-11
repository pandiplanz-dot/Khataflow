<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Model;

/**
 * Shared by every document sent to a customer: invoices, estimates and credit notes.
 * Works out the GST treatment, copies the customer's details onto the document, fills the
 * totals, and (after the document is saved) replaces its lines.
 */
class SalesDocumentWriter
{
    public function __construct(private InvoiceCalculator $calculator, private DocumentLines $documentLines) {}

    /**
     * Fill $document without saving it. The tax treatment is worked out from the customer and
     * place of supply unless given (a credit note follows its invoice).
     *
     * @return array the calculator result, to pass to replaceLines() once the document is saved
     */
    public function fill(Model $document, Company $company, Contact $customer, array $data, array $lines, ?bool $interState = null, ?bool $chargesTax = null): array
    {
        $interState ??= self::isInterState($customer, $company, $data['place_of_supply_id'] ?? null);
        $chargesTax ??= $company->chargesTax();

        $result = $this->calculator->calculate(
            $this->documentLines->prepare($lines),
            $interState,
            $chargesTax,
            (bool) $company->round_off_total,
        );

        $document->fill($data + DocumentLines::totals($result) + [
            'is_inter_state' => $interState,
            'charges_tax' => $chargesTax,
            'customer_name' => $customer->company_name ?: $customer->display_name,
            'customer_gstin' => $customer->gstin,
            'customer_gst_treatment' => $customer->gst_treatment,
            'billing_address' => $customer->addressText('billing'),
            'shipping_address' => $customer->addressText('shipping'),
        ]);

        return $result;
    }

    public function replaceLines(Model $document, array $result): void
    {
        $document->items()->delete();
        foreach ($result['lines'] as $position => $line) {
            $document->items()->create(['position' => $position + 1] + $line);
        }
    }

    /**
     * Overseas and SEZ customers are always inter-state; otherwise compare the place of supply
     * with the company's own state.
     */
    public static function isInterState(Contact $customer, Company $company, ?int $placeOfSupplyId): bool
    {
        if (in_array($customer->gst_treatment, ['overseas', 'sez'], true)) {
            return true;
        }

        return $placeOfSupplyId !== null && $placeOfSupplyId !== $company->state_id;
    }
}
