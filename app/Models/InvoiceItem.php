<?php

namespace App\Models;

use App\Models\Concerns\IsDocumentLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceItem extends Model
{
    use IsDocumentLine;

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
