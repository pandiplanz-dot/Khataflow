<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Contact;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreditNoteService
{
    public function __construct(private SalesDocumentWriter $writer, private NumberSeries $numbers) {}

    /**
     * Issue a credit note against an unpaid invoice and apply it to that invoice at once.
     * The credit note copies the invoice's tax treatment, and cannot exceed what is still owed.
     */
    public function create(Company $company, User $user, Invoice $invoice, array $data, array $lines): CreditNote
    {
        return DB::transaction(function () use ($company, $user, $invoice, $data, $lines) {
            // Lock the invoice so a payment recorded at the same moment cannot push it below zero.
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! in_array($invoice->status, Invoice::UNPAID, true)) {
                throw ValidationException::withMessages(['invoice_id' => 'Credit notes can only be issued against a sent, unpaid invoice.']);
            }

            $note = new CreditNote([
                'invoice_id' => $invoice->id,
                'contact_id' => $invoice->contact_id,
                'place_of_supply_id' => $invoice->place_of_supply_id,
                'created_by' => $user->id,
            ]);
            $result = $this->writer->fill(
                $note, $company, Contact::findOrFail($invoice->contact_id), $data, $lines,
                interState: $invoice->is_inter_state,
                chargesTax: $invoice->charges_tax,
            );

            if ((int) round((float) $result['total'] * 100) > (int) round((float) $invoice->balance_due * 100)) {
                throw ValidationException::withMessages([
                    'lines' => 'The credit note total ('.$result['total'].') is more than the balance due on '.$invoice->invoice_number.' ('.$invoice->balance_due.').',
                ]);
            }

            $note->credit_note_number = $this->numbers->next($company, 'credit_note', Carbon::parse($data['credit_note_date']),
                fn (string $n) => CreditNote::where('credit_note_number', $n)->exists());
            $note->save();
            $this->writer->replaceLines($note, $result);

            $invoice->refreshPaymentStatus();

            return $note;
        });
    }

    public function delete(CreditNote $note): void
    {
        DB::transaction(function () use ($note) {
            $invoice = Invoice::whereKey($note->invoice_id)->lockForUpdate()->first();
            $note->delete(); // lines cascade
            $invoice?->refreshPaymentStatus();
        });
    }
}
