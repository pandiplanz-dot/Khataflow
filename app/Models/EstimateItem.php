<?php

namespace App\Models;

use App\Models\Concerns\IsDocumentLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EstimateItem extends Model
{
    use IsDocumentLine;

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }
}
