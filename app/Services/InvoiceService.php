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
    public function __construct(private SalesDocumentWriter $writer, private NumberSeries $numbers) {}

    /**
     * @param  array  $data  validated invoice fields (InvoiceRequest::invoiceData)
     * @param  array  $lines  validated lines (InvoiceRequest::lines)
     */
    public function create(Company $company, User $user, array $data, array $lines, bool $autoNumber): Invoice
    {
        return DB::transaction(function () use ($company, $user, $data, $lines, $autoNumber) {
            if ($autoNumber || blank($data['invoice_number'] ?? null)) {
                $data['invoice_number'] = $this->nextNumber($company, $data['invoice_date']);
            }

            $invoice = new Invoice(['status' => Invoice::DRAFT, 'created_by' => $user->id]);
            $invoice->company_id = $company->id; // also when no one is signed in (scheduled jobs)

            return $this->fillAndSave($invoice, $company, $data, $lines);
        });
    }

    public function update(Invoice $invoice, Company $company, array $data, array $lines): Invoice
    {
        return DB::transaction(fn () => $this->fillAndSave($invoice, $company, $data, $lines));
    }

    public function nextNumber(Company $company, string $date): string
    {
        return $this->numbers->next($company, 'invoice', Carbon::parse($date),
            fn (string $n) => Invoice::withoutGlobalScope('company')->where('company_id', $company->id)->where('invoice_number', $n)->exists());
    }

    private function fillAndSave(Invoice $invoice, Company $company, array $data, array $lines): Invoice
    {
        $result = $this->writer->fill($invoice, $company, Contact::findOrFail($data['contact_id']), $data, $lines);
        // Only invoices without payments or credits are saved here, so nothing is settled yet.
        $invoice->balance_due = $result['total'];
        $invoice->save();
        $this->writer->replaceLines($invoice, $result);

        return $invoice;
    }
}
