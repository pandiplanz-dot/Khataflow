<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class RecurringInvoice extends Model
{
    use Auditable, BelongsToCompany;

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const STOPPED = 'stopped';

    public const COMPLETED = 'completed';

    public const UNITS = ['week' => 'Week', 'month' => 'Month', 'year' => 'Year'];

    public const AFTER_CREATE = [
        'draft' => 'Save as draft for me to review',
        'sent' => 'Mark as sent',
        'email' => 'Email it to the customer',
    ];

    protected $fillable = [
        'company_id', 'contact_id', 'profile_name', 'repeat_every', 'repeat_unit', 'start_date', 'end_date',
        'next_run_date', 'last_run_date', 'occurrences', 'status', 'after_create', 'payment_term_id',
        'place_of_supply_id', 'total', 'customer_notes', 'terms', 'last_error', 'created_by',
    ];

    protected $auditExclude = ['last_error'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
            'next_run_date' => 'date:Y-m-d',
            'last_run_date' => 'date:Y-m-d',
            'repeat_every' => 'integer',
            'occurrences' => 'integer',
            'contact_id' => 'integer',
            'payment_term_id' => 'integer',
            'place_of_supply_id' => 'integer',
            'total' => 'decimal:2',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(RecurringInvoiceItem::class)->orderBy('position');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    /** The date of the n-th invoice (0 = the start date). */
    public function occurrenceDate(int $n): Carbon
    {
        $start = Carbon::parse($this->start_date)->startOfDay();
        $periods = $n * $this->repeat_every;

        return match ($this->repeat_unit) {
            'week' => $start->addWeeks($periods),
            'year' => $start->addYearsNoOverflow($periods),
            default => $start->addMonthsNoOverflow($periods),
        };
    }

    /** The date of invoice number $occurrences, or null when the profile has ended. */
    public function scheduleDate(int $occurrences): ?Carbon
    {
        $date = $this->occurrenceDate($occurrences);

        return $this->end_date && $date->gt($this->end_date) ? null : $date;
    }

    /** @return list<string> the next few invoice dates, for display */
    public function upcoming(int $count = 3): array
    {
        if ($this->status !== self::ACTIVE && $this->status !== self::PAUSED) {
            return [];
        }
        $dates = [];
        for ($n = $this->occurrences; count($dates) < $count && $n < $this->occurrences + $count; $n++) {
            if ($date = $this->scheduleDate($n)) {
                $dates[] = $date->toDateString();
            }
        }

        return $dates;
    }

    public function frequencyLabel(): string
    {
        $unit = $this->repeat_unit;

        return $this->repeat_every === 1
            ? ['week' => 'Weekly', 'month' => 'Monthly', 'year' => 'Yearly'][$unit]
            : "Every {$this->repeat_every} {$unit}s";
    }

    public function isDue(CarbonInterface $today): bool
    {
        return $this->status === self::ACTIVE && $this->next_run_date !== null && $this->next_run_date->lte($today);
    }
}
