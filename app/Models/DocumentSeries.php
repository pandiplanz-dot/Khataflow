<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * How a company numbers one kind of document (invoices, payments): prefix, zero padding
 * and whether numbering restarts every financial year.
 */
class DocumentSeries extends Model
{
    use BelongsToCompany;

    protected $table = 'document_series';

    protected $fillable = ['company_id', 'type', 'prefix', 'padding', 'reset_yearly'];

    protected function casts(): array
    {
        return [
            'padding' => 'integer',
            'reset_yearly' => 'boolean',
        ];
    }
}
