<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A one-off cost paid directly (rent, fuel, travel), with optional GST and a receipt.
 */
class Expense extends Model
{
    use Auditable, BelongsToCompany;

    protected $fillable = [
        'expense_date', 'expense_category_id', 'contact_id', 'payment_mode_id', 'reference', 'hsn_sac',
        'amount_includes_tax', 'tax_rate', 'is_inter_state', 'taxable_amount', 'cgst_amount', 'sgst_amount', 'igst_amount',
        'total', 'notes', 'receipt_path', 'receipt_name', 'created_by',
    ];

    protected $hidden = ['receipt_path'];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date:Y-m-d',
            'expense_category_id' => 'integer',
            'contact_id' => 'integer',
            'payment_mode_id' => 'integer',
            'amount_includes_tax' => 'boolean',
            'tax_rate' => 'decimal:2',
            'is_inter_state' => 'boolean',
            'taxable_amount' => 'decimal:2',
            'cgst_amount' => 'decimal:2',
            'sgst_amount' => 'decimal:2',
            'igst_amount' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class)->withTrashed();
    }

    public function mode(): BelongsTo
    {
        return $this->belongsTo(PaymentMode::class, 'payment_mode_id');
    }
}
