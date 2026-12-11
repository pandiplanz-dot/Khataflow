<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class EstimateService
{
    public function __construct(
        private SalesDocumentWriter $writer,
        private NumberSeries $numbers,
        private InvoiceService $invoices,
    ) {}

    public function create(Company $company, User $user, array $data, array $lines): Estimate
    {
        return DB::transaction(function () use ($company, $user, $data, $lines) {
            $data['estimate_number'] = $this->numbers->next($company, 'estimate', Carbon::parse($data['estimate_date']),
                fn (string $n) => Estimate::where('estimate_number', $n)->exists());

            return $this->fillAndSave(new Estimate(['status' => Estimate::DRAFT, 'created_by' => $user->id]), $company, $data, $lines);
        });
    }

    public function update(Estimate $estimate, Company $company, array $data, array $lines): Estimate
    {
        return DB::transaction(fn () => $this->fillAndSave($estimate, $company, $data, $lines));
    }

    /**
     * Turn the estimate into a draft invoice dated today, with the same customer and lines.
     * Totals are worked out again, so the invoice reflects the company's current round-off setting.
     */
    public function convertToInvoice(Estimate $estimate, Company $company, User $user): Invoice
    {
        return DB::transaction(function () use ($estimate, $company, $user) {
            $estimate = Estimate::whereKey($estimate->id)->lockForUpdate()->firstOrFail();
            abort_if($estimate->status === Estimate::INVOICED, 409, 'This estimate has already been invoiced.');

            $customer = Contact::findOrFail($estimate->contact_id);
            $term = $customer->paymentTerm;
            $date = today();

            $invoice = $this->invoices->create($company, $user, [
                'contact_id' => $estimate->contact_id,
                'invoice_date' => $date->toDateString(),
                'due_date' => $date->copy()->addDays($term?->days ?? 0)->toDateString(),
                'payment_term_id' => $term?->id,
                'place_of_supply_id' => $estimate->place_of_supply_id,
                'customer_notes' => $estimate->customer_notes,
                'terms' => $estimate->terms,
            ], $this->linesOf($estimate), autoNumber: true);

            $estimate->update(['status' => Estimate::INVOICED, 'invoice_id' => $invoice->id]);

            return $invoice;
        });
    }

    private function fillAndSave(Estimate $estimate, Company $company, array $data, array $lines): Estimate
    {
        $result = $this->writer->fill($estimate, $company, Contact::findOrFail($data['contact_id']), $data, $lines);
        $estimate->save();
        $this->writer->replaceLines($estimate, $result);

        return $estimate;
    }

    /** The estimate's saved lines in the shape the invoice service validates and expects. */
    private function linesOf(Estimate $estimate): array
    {
        $rateIds = TaxRate::pluck('id', 'rate')->mapWithKeys(fn ($id, $rate) => [number_format((float) $rate, 2, '.', '') => $id]);

        return $estimate->items->map(fn ($line) => [
            'item_id' => $line->item_id,
            'name' => $line->name,
            'description' => $line->description,
            'hsn_sac' => $line->hsn_sac,
            'quantity' => $line->quantity,
            'rate' => $line->rate,
            'discount_percent' => $line->discount_percent,
            // A rate deleted since the estimate was made falls back to exempt rather than failing.
            'tax_preference' => $line->tax_preference === 'taxable' && ! isset($rateIds[$line->tax_rate]) ? 'exempt' : $line->tax_preference,
            'tax_rate_id' => $line->tax_preference === 'taxable' ? ($rateIds[$line->tax_rate] ?? null) : null,
        ])->all();
    }
}
