<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A balanced set of debits and credits. Automatic entries point at the document that made
 * them (source); manual journals have a JV number instead.
 */
class JournalEntry extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = ['company_id', 'entry_date', 'journal_number', 'reference', 'source_type', 'source_id', 'narration', 'created_by'];

    protected function casts(): array
    {
        return ['entry_date' => 'date:Y-m-d'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isManual(): bool
    {
        return $this->source_type === null;
    }

    /** Automatic entries follow their documents, which are audited themselves. */
    public function shouldAudit(): bool
    {
        return $this->journal_number !== null;
    }
}
