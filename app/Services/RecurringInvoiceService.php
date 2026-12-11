<?php

namespace App\Services;

use App\Mail\InvoiceMail;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\PaymentTerm;
use App\Models\RecurringInvoice;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Saves recurring profiles and creates the invoices that are due.
 *
 * The daily job (khataflow:run-recurring) catches up: if it did not run for a few days,
 * each missed date gets its own invoice, dated on the day it was due.
 */
class RecurringInvoiceService
{
    /** At most this many invoices per profile in one run, so a bad start date cannot flood the books. */
    public const CATCH_UP_LIMIT = 12;

    public function __construct(
        private InvoiceService $invoices,
        private SalesDocumentWriter $writer,
        private AuditLog $audit,
    ) {}

    public function save(?RecurringInvoice $profile, Company $company, User $user, array $data, array $lines): RecurringInvoice
    {
        return DB::transaction(function () use ($profile, $company, $user, $data, $lines) {
            $profile ??= new RecurringInvoice(['company_id' => $company->id, 'created_by' => $user->id, 'status' => RecurringInvoice::ACTIVE]);

            // The amount of each invoice, worked out the same way the invoice will be.
            $preview = new Invoice;
            $result = $this->writer->fill($preview, $company, Contact::findOrFail($data['contact_id']), $data, $lines);

            $scheduleChanged = ! $profile->exists
                || $profile->start_date?->toDateString() !== $data['start_date']
                || $profile->repeat_every !== (int) $data['repeat_every']
                || $profile->repeat_unit !== $data['repeat_unit'];

            $profile->fill($data + ['total' => $result['total'], 'last_error' => null]);
            if ($scheduleChanged) {
                // A new schedule starts counting again from its start date.
                $profile->occurrences = 0;
            }
            $profile->next_run_date = $this->nextDate($profile);
            if ($profile->status === RecurringInvoice::COMPLETED && $profile->next_run_date) {
                $profile->status = RecurringInvoice::ACTIVE; // end date moved later
            }
            $profile->save();

            $profile->items()->delete();
            foreach (array_values($lines) as $i => $line) {
                $profile->items()->create(['position' => $i + 1] + array_intersect_key($line, array_flip([
                    'item_id', 'name', 'description', 'hsn_sac', 'quantity', 'rate', 'discount_percent', 'tax_preference', 'tax_rate_id',
                ])));
            }

            return $profile;
        });
    }

    /** @return array{created: int, failed: int} */
    public function runDue(CarbonInterface $today): array
    {
        $created = $failed = 0;
        $ids = RecurringInvoice::withoutGlobalScope('company')
            ->where('status', RecurringInvoice::ACTIVE)
            ->whereDate('next_run_date', '<=', $today->toDateString())
            ->pluck('id');

        foreach ($ids as $id) {
            for ($i = 0; $i < self::CATCH_UP_LIMIT; $i++) {
                $result = $this->generateNext($id, $today);
                if ($result === null) {
                    break;
                }
                $result ? $created++ : $failed++;
                if (! $result) {
                    break;
                }
            }
        }

        return ['created' => $created, 'failed' => $failed];
    }

    /**
     * Create the next invoice of the profile if it is due on or before $today.
     *
     * @return bool|null true when created, false when it failed, null when nothing was due
     */
    public function generateNext(int $profileId, CarbonInterface $today): ?bool
    {
        try {
            $invoice = DB::transaction(function () use ($profileId, $today) {
                // Locked so two runs at once cannot make the same invoice twice.
                $profile = RecurringInvoice::withoutGlobalScope('company')->with('items')->lockForUpdate()->find($profileId);
                if (! $profile || ! $profile->isDue($today)) {
                    return null;
                }

                $invoice = $this->createInvoice($profile, Carbon::parse($profile->next_run_date));

                $profile->occurrences++;
                $profile->last_run_date = $invoice->invoice_date;
                $profile->next_run_date = $this->nextDate($profile);
                $profile->last_error = null;
                if ($profile->next_run_date === null) {
                    $profile->status = RecurringInvoice::COMPLETED;
                }
                $this->audit->withoutLogging(fn () => $profile->save());

                return $invoice;
            });
        } catch (\Throwable $e) {
            Log::warning("Recurring invoice {$profileId} failed: {$e->getMessage()}");
            RecurringInvoice::withoutGlobalScope('company')->whereKey($profileId)
                ->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);

            return false;
        }

        if ($invoice === null) {
            return null;
        }

        $this->sendIfAsked($invoice);

        return true;
    }

    private function createInvoice(RecurringInvoice $profile, Carbon $date): Invoice
    {
        $company = Company::findOrFail($profile->company_id);
        $contact = Contact::withoutGlobalScope('company')->findOrFail($profile->contact_id);
        $term = $profile->payment_term_id ? PaymentTerm::withoutGlobalScope('company')->find($profile->payment_term_id) : null;
        $creator = User::find($profile->created_by) ?? $company->users()->wherePivot('is_owner', true)->firstOrFail();

        $data = [
            'contact_id' => $contact->id,
            'invoice_number' => '',
            'invoice_date' => $date->toDateString(),
            'due_date' => $date->copy()->addDays($term?->days ?? 0)->toDateString(),
            'payment_term_id' => $term?->id,
            'place_of_supply_id' => $contact->gst_treatment === 'overseas' ? null : $profile->place_of_supply_id,
            'customer_notes' => $profile->customer_notes,
            'terms' => $profile->terms,
        ];
        $lines = $profile->items->map(fn ($l) => $l->only(['item_id', 'name', 'description', 'hsn_sac', 'quantity', 'rate', 'discount_percent', 'tax_preference', 'tax_rate_id']))->all();

        $invoice = $this->invoices->create($company, $creator, $data, $lines, true);
        $invoice->recurring_invoice_id = $profile->id;
        if ($profile->after_create !== 'draft') {
            $invoice->status = Invoice::SENT;
            $invoice->sent_at = now();
        }
        $invoice->save();

        return $invoice;
    }

    private function sendIfAsked(Invoice $invoice): void
    {
        $profile = RecurringInvoice::withoutGlobalScope('company')->find($invoice->recurring_invoice_id);
        $email = Contact::withoutGlobalScope('company')->withTrashed()->find($invoice->contact_id)?->email;
        if ($profile?->after_create !== 'email' || ! $email) {
            return;
        }

        $company = $invoice->company;
        $body = "Dear {$invoice->customer_name},\n\n"
            ."Please find attached invoice {$invoice->invoice_number} for ".Money::inr($invoice->total)
            .", due on {$invoice->due_date->format('d M Y')}.\n\nThank you for your business.\n\nRegards,\n{$company->name}";

        try {
            Mail::to($email)->send(new InvoiceMail($invoice, "Invoice {$invoice->invoice_number} from {$company->name}", $body));
            $this->audit->action($invoice, 'emailed', ['to' => $email]);
        } catch (\Throwable $e) {
            // The invoice exists either way; the failure is shown on the profile.
            Log::warning("Recurring invoice email for {$invoice->invoice_number} failed: {$e->getMessage()}");
            $profile->update(['last_error' => 'Invoice '.$invoice->invoice_number.' was created but the email failed: '.mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    private function nextDate(RecurringInvoice $profile): ?string
    {
        return $profile->scheduleDate($profile->occurrences)?->toDateString();
    }
}
