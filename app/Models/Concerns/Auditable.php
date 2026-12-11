<?php

namespace App\Models\Concerns;

use App\Services\AuditLog;

/**
 * Records created, updated and deleted events of the model in the audit log.
 *
 * A model can set $auditExclude for fields not worth recording, and override
 * auditLabel() / shouldAudit().
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($model) => $model->shouldAudit() && app(AuditLog::class)->record($model, 'created'));
        static::updated(fn ($model) => $model->shouldAudit() && app(AuditLog::class)->record($model, 'updated'));
        static::deleted(fn ($model) => $model->shouldAudit() && app(AuditLog::class)->record($model, 'deleted'));
    }

    public function shouldAudit(): bool
    {
        return true;
    }

    /** How the record is named in the log, e.g. "INV-2026-27/0001" or "Acme Traders". */
    public function auditLabel(): string
    {
        foreach (['invoice_number', 'estimate_number', 'credit_note_number', 'payment_number', 'bill_number', 'journal_number', 'profile_name', 'display_name', 'name'] as $field) {
            if (filled($this->getAttribute($field))) {
                return (string) $this->getAttribute($field);
            }
        }

        return '#'.$this->getKey();
    }

    /** @return list<string> */
    public function auditExcluded(): array
    {
        return array_merge(['created_at', 'updated_at', 'deleted_at', 'company_id', 'created_by'], $this->auditExclude ?? []);
    }
}
