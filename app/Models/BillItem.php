<?php

namespace App\Models;

use App\Models\Concerns\IsDocumentLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillItem extends Model
{
    use IsDocumentLine;

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }
}
