<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Validator;

/**
 * Validation shared by payments received (against invoices) and payments made (against bills):
 * each row must be an unpaid document of the chosen contact, no row may exceed that document's
 * balance, and the rows must add up exactly to the amount paid.
 */
trait ValidatesAllocations
{
    /** Rows left at zero are documents the payment is not applied to. */
    protected function prepareAllocations(): void
    {
        $allocations = collect($this->input('allocations', []))
            ->filter(fn ($a) => is_array($a) && (float) ($a['amount'] ?? 0) > 0)
            ->values()
            ->all();

        $this->merge(['allocations' => $allocations]);
    }

    protected function allocationRules(string $documentKey): array
    {
        return [
            'allocations' => ['required', 'array', 'min:1'],
            "allocations.*.{$documentKey}" => ['required', 'integer', 'distinct'],
            'allocations.*.amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];
    }

    protected function allocationMessages(string $documentLabel): array
    {
        return [
            'allocations.required' => "Apply the payment to at least one {$documentLabel}.",
            'allocations.min' => "Apply the payment to at least one {$documentLabel}.",
        ];
    }

    /**
     * @param  class-string<Model>  $model  Invoice or Bill (company-scoped, with an UNPAID constant)
     */
    protected function checkAllocations(Validator $validator, string $model, string $documentKey, string $numberField, string $documentLabel, string $contactLabel): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $documents = $model::whereIn('id', array_column($this->input('allocations'), $documentKey))->get()->keyBy('id');
        $appliedPaise = 0;

        foreach ($this->input('allocations') as $i => $allocation) {
            $document = $documents->get($allocation[$documentKey]);
            $paise = (int) round(((float) $allocation['amount']) * 100);
            $appliedPaise += $paise;

            if (! $document || $document->contact_id !== (int) $this->input('contact_id') || ! in_array($document->status, $model::UNPAID, true)) {
                $validator->errors()->add("allocations.{$i}.amount", "This is not an unpaid {$documentLabel} of the {$contactLabel}.");
            } elseif ($paise > (int) round(((float) $document->balance_due) * 100)) {
                $validator->errors()->add("allocations.{$i}.amount", "More than the balance due on {$document->{$numberField}}.");
            }
        }

        if ($appliedPaise !== (int) round(((float) $this->input('amount')) * 100)) {
            $validator->errors()->add('amount', "The amount must equal the total applied to {$documentLabel}s.");
        }
    }
}
