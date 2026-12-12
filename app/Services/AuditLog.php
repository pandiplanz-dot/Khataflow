<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Writes the audit trail. Changes store only the fields that changed, as [old, new].
 */
class AuditLog
{
    /** Turned off while the ledger is rebuilt or demo data is seeded. */
    private bool $paused = false;

    /** Who to name when no user is signed in, e.g. a customer using the portal. */
    private ?string $actor = null;

    public function record(Model $model, string $event, array $extra = []): bool
    {
        if ($this->paused) {
            return true;
        }

        $companyId = $model instanceof Company ? $model->getKey() : $model->getAttribute('company_id');
        if (! $companyId) {
            return true;
        }

        $changes = match ($event) {
            'updated' => $this->diff($model),
            default => null,
        };
        if ($event === 'updated' && $changes === []) {
            return true; // only excluded fields (timestamps) changed
        }

        $this->write((int) $companyId, self::type($model), $model->getKey(),
            method_exists($model, 'auditLabel') ? $model->auditLabel() : '#'.$model->getKey(),
            $event, $extra !== [] ? array_merge($changes ?? [], $extra) : $changes);

        return true;
    }

    /** An entry about something that is not a company-owned model, e.g. a user given access. */
    public function custom(int $companyId, string $type, ?int $id, string $label, string $event, array $details = []): void
    {
        if (! $this->paused) {
            $this->write($companyId, $type, $id, $label, $event, $details === [] ? null : array_map(fn ($v) => [null, $v], $details));
        }
    }

    private function write(int $companyId, string $type, mixed $id, string $label, string $event, ?array $changes): void
    {
        $user = auth()->user();
        ActivityLog::withoutGlobalScope('company')->create([
            'company_id' => $companyId,
            'user_id' => $this->actor ? null : $user?->id,
            'user_name' => $this->actor ?? $user?->name,
            'subject_type' => $type,
            'subject_id' => $id,
            'subject_label' => Str::limit($label, 185),
            'event' => $event,
            'changes' => $changes,
            'ip_address' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /** A named action that is not a plain save, e.g. "emailed" with the recipient. */
    public function action(Model $model, string $event, array $details = []): void
    {
        $this->record($model, $event, array_map(fn ($v) => [null, $v], $details));
    }

    public function actingAs(string $name, callable $callback): mixed
    {
        $was = $this->actor;
        $this->actor = $name;
        try {
            return $callback();
        } finally {
            $this->actor = $was;
        }
    }

    public function withoutLogging(callable $callback): mixed
    {
        $was = $this->paused;
        $this->paused = true;
        try {
            return $callback();
        } finally {
            $this->paused = $was;
        }
    }

    public static function type(Model|string $model): string
    {
        return Str::snake(class_basename($model));
    }

    private function diff(Model $model): array
    {
        $excluded = method_exists($model, 'auditExcluded') ? $model->auditExcluded() : [];
        $hidden = $model->getHidden();
        $changes = [];
        foreach ($model->getChanges() as $field => $new) {
            if (in_array($field, $excluded, true) || in_array($field, $hidden, true)) {
                continue;
            }
            $old = $model->getOriginal($field);
            $changes[$field] = [self::scalar($old), self::scalar($model->getAttribute($field))];
            if ($changes[$field][0] === $changes[$field][1]) {
                unset($changes[$field]); // e.g. "100" vs "100.00"
            }
        }

        return $changes;
    }

    private static function scalar(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => $value->format($value->format('H:i:s') === '00:00:00' ? 'Y-m-d' : 'Y-m-d H:i'),
            $value instanceof \BackedEnum => $value->value,
            is_bool($value) => $value ? 'Yes' : 'No',
            is_array($value) => json_encode($value),
            is_object($value) => (string) json_encode($value),
            default => $value,
        };
    }
}
