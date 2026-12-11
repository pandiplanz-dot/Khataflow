<?php

namespace App\Observers;

use App\Services\Ledger;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps each document's journal entry in step with the document itself.
 */
class LedgerObserver
{
    public function __construct(private Ledger $ledger) {}

    public function saved(Model $document): void
    {
        $this->ledger->sync($document);
    }

    public function deleted(Model $document): void
    {
        $this->ledger->remove($document);
    }
}
