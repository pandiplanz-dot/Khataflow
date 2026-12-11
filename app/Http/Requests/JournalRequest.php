<?php

namespace App\Http\Requests;

use App\Services\Ledger;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class JournalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Permission middleware on the route already checked access.
    }

    /** Drop rows the user left empty, and turn blank amounts into zero. */
    protected function prepareForValidation(): void
    {
        $lines = collect($this->input('lines', []))
            ->filter(fn ($l) => is_array($l) && (filled($l['account_id'] ?? null) || filled($l['debit'] ?? null) || filled($l['credit'] ?? null)))
            ->map(fn ($l) => [
                'account_id' => $l['account_id'] ?? null,
                'description' => $l['description'] ?? null,
                'debit' => filled($l['debit'] ?? null) ? str_replace(',', '', (string) $l['debit']) : '0',
                'credit' => filled($l['credit'] ?? null) ? str_replace(',', '', (string) $l['credit']) : '0',
            ])
            ->values()->all();

        $this->merge(['lines' => $lines]);
    }

    public function rules(): array
    {
        $companyId = $this->user()->current_company_id;

        return [
            'entry_date' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:60'],
            'narration' => ['required', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:2', 'max:100'],
            'lines.*.account_id' => ['required', 'integer', Rule::exists('accounts', 'id')
                ->where('company_id', $companyId)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', config('khataflow.journal_locked_accounts')))],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.debit' => ['required', 'numeric', 'min:0', 'max:9999999999999', 'decimal:0,2'],
            'lines.*.credit' => ['required', 'numeric', 'min:0', 'max:9999999999999', 'decimal:0,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'lines.min' => 'A journal needs at least two lines.',
            'lines.*.account_id.required' => 'Choose an account.',
            'lines.*.account_id.exists' => 'Choose an active account. Receivable and payable balances come from invoices, bills and payments only.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $debit = $credit = 0;
                foreach ($this->input('lines') as $i => $line) {
                    $d = Ledger::paise($line['debit']);
                    $c = Ledger::paise($line['credit']);
                    if (($d > 0) === ($c > 0)) {
                        $validator->errors()->add("lines.{$i}.debit", 'Enter either a debit or a credit on each line.');
                    }
                    $debit += $d;
                    $credit += $c;
                }
                if ($debit !== $credit) {
                    $validator->errors()->add('lines', sprintf('Debits (%s) and credits (%s) must be equal.', Ledger::rupees($debit), Ledger::rupees($credit)));
                }
            },
        ];
    }
}
