<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ReminderRule extends Model
{
    use Auditable, BelongsToCompany;

    /** Placeholders the subject and message can use. */
    public const PLACEHOLDERS = [
        '{customer_name}' => 'Customer name',
        '{invoice_number}' => 'Invoice number',
        '{invoice_date}' => 'Invoice date',
        '{due_date}' => 'Due date',
        '{amount_due}' => 'Balance due',
        '{days_overdue}' => 'Days past the due date',
        '{company_name}' => 'Your company name',
    ];

    protected $fillable = ['company_id', 'days', 'subject', 'body', 'is_active'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'is_active' => 'boolean'];
    }

    public function label(): string
    {
        $n = abs($this->days);
        $unit = $n === 1 ? 'day' : 'days';

        return match (true) {
            $this->days < 0 => "{$n} {$unit} before the due date",
            $this->days === 0 => 'On the due date',
            default => "{$n} {$unit} after the due date",
        };
    }

    public function auditLabel(): string
    {
        return $this->label();
    }
}
