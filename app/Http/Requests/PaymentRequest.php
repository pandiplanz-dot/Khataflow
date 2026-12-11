<?php

namespace App\Http\Requests;

use App\Models\Contact;
use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    protected function prepareForValidation(): void
    {
        // Rows left at zero are invoices the payment is not applied to.
        $allocations = collect($this->input('allocations', []))
            ->filter(fn ($a) => is_array($a) && (float) ($a['amount'] ?? 0) > 0)
            ->values()
            ->all();

        $this->merge(['allocations' => $allocations]);
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;

        return [
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')
                ->where('company_id', $companyId)->where('type', Contact::CUSTOMER)],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_mode_id' => ['nullable', 'integer', Rule::exists('payment_modes', 'id')->where('company_id', $companyId)],
            'reference' => ['nullable', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.invoice_id' => ['required', 'integer', 'distinct'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'payment_date.before_or_equal' => 'The payment date cannot be in the future.',
            'allocations.required' => 'Apply the payment to at least one invoice.',
            'allocations.min' => 'Apply the payment to at least one invoice.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $invoices = Invoice::whereIn('id', array_column($this->input('allocations'), 'invoice_id'))->get()->keyBy('id');
                $appliedPaise = 0;

                foreach ($this->input('allocations') as $i => $allocation) {
                    $invoice = $invoices->get($allocation['invoice_id']);
                    $paise = (int) round(((float) $allocation['amount']) * 100);
                    $appliedPaise += $paise;

                    if (! $invoice || $invoice->contact_id !== (int) $this->input('contact_id') || ! in_array($invoice->status, Invoice::UNPAID, true)) {
                        $validator->errors()->add("allocations.{$i}.amount", 'This invoice is not an unpaid invoice of the customer.');
                    } elseif ($paise > (int) round(((float) $invoice->balance_due) * 100)) {
                        $validator->errors()->add("allocations.{$i}.amount", "More than the balance due on {$invoice->invoice_number}.");
                    }
                }

                if ($appliedPaise !== (int) round(((float) $this->input('amount')) * 100)) {
                    $validator->errors()->add('amount', 'The amount received must equal the total applied to invoices.');
                }
            },
        ];
    }
}
