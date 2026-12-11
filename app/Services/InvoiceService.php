<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(private InvoiceCalculator $calculator, private NumberSeries $numbers, private DocumentLines $documentLines) {}

    /**
     * @param  array  $data  validated invoice fields (InvoiceRequest::invoiceData)
     * @param  array  $lines  validated lines (InvoiceRequest::lines)
     */
    public function create(Company $company, User $user, array $data, array $lines, bool $autoNumber): Invoice
    {
        return DB::transaction(function () use ($company, $user, $data, $lines, $autoNumber) {
            if ($autoNumber || blank($data['invoice_number'] ?? null)) {
                $data['invoice_number'] = $this->numbers->next(
                    $company,
                    'invoice',
                    Carbon::parse($data['invoice_date']),
                    fn (string $n) => Invoice::where('invoice_number', $n)->exists(),
                );
            }

            $invoice = new Invoice(['status' => Invoice::DRAFT, 'created_by' => $user->id]);

            return $this->fillAndSave($invoice, $company, $data, $lines);
        });
    }

    public function update(Invoice $invoice, Company $company, array $data, array $lines): Invoice
    {
        return DB::transaction(fn () => $this->fillAndSave($invoice, $company, $data, $lines));
    }

    private function fillAndSave(Invoice $invoice, Company $company, array $data, array $lines): Invoice
    {
        $contact = Contact::findOrFail($data['contact_id']);
        $interState = $this->isInterState($contact, $company, $data['place_of_supply_id'] ?? null);
        $chargesTax = $company->chargesTax();

        $result = $this->calculator->calculate(
            $this->documentLines->prepare($lines),
            $interState,
            $chargesTax,
            (bool) $company->round_off_total,
        );

        $invoice->fill($data + [
            'is_inter_state' => $interState,
            'charges_tax' => $chargesTax,
            'customer_name' => $contact->company_name ?: $contact->display_name,
            'customer_gstin' => $contact->gstin,
            'customer_gst_treatment' => $contact->gst_treatment,
            'billing_address' => $contact->addressText('billing'),
            'shipping_address' => $contact->addressText('shipping'),
            'subtotal' => $result['subtotal'],
            'cgst_total' => $result['cgst_total'],
            'sgst_total' => $result['sgst_total'],
            'igst_total' => $result['igst_total'],
            'round_off' => $result['round_off'],
            'total' => $result['total'],
            'balance_due' => $result['total'],
        ]);
        $invoice->save();

        $invoice->items()->delete();
        foreach ($result['lines'] as $position => $line) {
            $invoice->items()->create(['position' => $position + 1] + $line);
        }

        return $invoice;
    }

    /**
     * Overseas and SEZ customers are always inter-state; otherwise compare the place of supply
     * with the company's own state.
     */
    public function isInterState(Contact $contact, Company $company, ?int $placeOfSupplyId): bool
    {
        if (in_array($contact->gst_treatment, ['overseas', 'sez'], true)) {
            return true;
        }

        return $placeOfSupplyId !== null && $placeOfSupplyId !== $company->state_id;
    }
}
