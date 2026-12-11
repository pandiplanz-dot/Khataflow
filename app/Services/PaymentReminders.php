<?php

namespace App\Services;

use App\Mail\InvoiceMail;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Invoice;
use App\Models\ReminderRule;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails payment reminders for unpaid invoices.
 *
 * Each rule sends at most once per invoice: the invoice_reminders row is written before the
 * email (a unique key on invoice + rule), so two runs at the same time cannot both send.
 */
class PaymentReminders
{
    /** If the job did not run for a few days, reminders this many days late are still sent. */
    public const GRACE_DAYS = 3;

    public function __construct(private AuditLog $audit) {}

    /** @return array{subject: string, body: string} */
    public function render(string $subject, string $body, Invoice $invoice, CarbonInterface $today): array
    {
        $company = Company::find($invoice->company_id);
        $values = [
            '{customer_name}' => $invoice->customer_name,
            '{invoice_number}' => $invoice->invoice_number,
            '{invoice_date}' => $invoice->invoice_date->format('d M Y'),
            '{due_date}' => $invoice->due_date->format('d M Y'),
            '{amount_due}' => Money::inr($invoice->balance_due),
            '{days_overdue}' => (string) max(0, (int) $invoice->due_date->diffInDays($today, false)),
            '{company_name}' => $company?->name ?? '',
        ];

        return ['subject' => strtr($subject, $values), 'body' => strtr($body, $values)];
    }

    /** The message offered when sending a reminder by hand: the first active rule after the due date, else a default. */
    public function manualTemplate(Invoice $invoice): array
    {
        $rule = ReminderRule::withoutGlobalScope('company')->where('company_id', $invoice->company_id)
            ->where('days', '>', 0)->orderByDesc('is_active')->orderBy('days')->first();
        [$subject, $body] = $rule ? [$rule->subject, $rule->body] : config('khataflow.default_reminder_rules')[1];

        return $this->render($subject, $body, $invoice, today());
    }

    /** @return array{sent: int, skipped: int, failed: int} */
    public function runDue(CarbonInterface $today): array
    {
        $sent = $skipped = $failed = 0;

        $rules = ReminderRule::withoutGlobalScope('company')->where('is_active', true)->get();
        foreach ($rules as $rule) {
            // An invoice is due for this rule when today is due_date + days, give or take the grace period.
            $latestDue = $today->copy()->subDays($rule->days);
            $earliestDue = $latestDue->copy()->subDays(self::GRACE_DAYS);

            $invoices = Invoice::withoutGlobalScope('company')
                ->where('company_id', $rule->company_id)
                ->whereIn('status', [Invoice::SENT, Invoice::PARTIALLY_PAID])
                ->where('balance_due', '>', 0)
                ->whereBetween('due_date', [$earliestDue->toDateString(), $latestDue->toDateString()])
                ->whereNotExists(fn ($q) => $q->from('invoice_reminders')
                    ->whereColumn('invoice_reminders.invoice_id', 'invoices.id')
                    ->where('invoice_reminders.reminder_rule_id', $rule->id))
                ->get();

            foreach ($invoices as $invoice) {
                $email = Contact::withoutGlobalScope('company')->withTrashed()->find($invoice->contact_id)?->email;
                if (! $email) {
                    $skipped++;

                    continue;
                }
                $message = $this->render($rule->subject, $rule->body, $invoice, $today);
                $this->send($invoice, $email, $message['subject'], $message['body'], $rule, null) ? $sent++ : $failed++;
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped, 'failed' => $failed];
    }

    /** Send one reminder. Returns false when it was already sent for this rule, or the email failed. */
    public function send(Invoice $invoice, string $to, string $subject, string $body, ?ReminderRule $rule, ?User $by): bool
    {
        try {
            $rowId = DB::table('invoice_reminders')->insertGetId([
                'company_id' => $invoice->company_id,
                'invoice_id' => $invoice->id,
                'reminder_rule_id' => $rule?->id,
                'sent_to' => $to,
                'sent_by' => $by?->id,
                'sent_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false; // another run already sent this reminder
        }

        try {
            Mail::to($to)->send(new InvoiceMail($invoice, $subject, $body));
        } catch (\Throwable $e) {
            DB::table('invoice_reminders')->where('id', $rowId)->delete(); // so the next run tries again
            Log::warning("Reminder for invoice {$invoice->invoice_number} failed: {$e->getMessage()}");

            return false;
        }

        $this->audit->action($invoice, 'reminder sent', ['to' => $to, 'reminder' => $rule?->label() ?? 'Sent by hand']);

        return true;
    }
}
