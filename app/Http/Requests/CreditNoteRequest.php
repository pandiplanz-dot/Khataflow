<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesLineItems;
use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreditNoteRequest extends FormRequest
{
    use ValidatesLineItems;

    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    protected function prepareForValidation(): void
    {
        $this->prepareLines();
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;

        return $this->lineRules($companyId) + [
            'invoice_id' => ['required', 'integer', Rule::exists('invoices', 'id')->where('company_id', $companyId)],
            'credit_note_date' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', Rule::in(array_keys(config('khataflow.credit_note_reasons')))],
            'customer_notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return $this->lineMessages() + [
            'credit_note_date.before_or_equal' => 'The credit note date cannot be in the future.',
            'reason.required' => 'Choose why the credit is being given.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $invoice = $this->invoice();
                if ($invoice && $this->input('credit_note_date') && $this->date('credit_note_date')?->lt($invoice->invoice_date)) {
                    $validator->errors()->add('credit_note_date', 'A credit note cannot be dated before its invoice.');
                }
            },
        ];
    }

    public function invoice(): ?Invoice
    {
        return Invoice::find($this->input('invoice_id'));
    }

    public function creditNoteData(): array
    {
        return $this->safe()->only(['credit_note_date', 'reason', 'customer_notes']);
    }
}
