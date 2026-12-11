<?php

use App\Models\Company;
use App\Services\CompanyService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchases: vendor bills, payments made against them, and expenses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained();
            // The vendor's own invoice number, unique per vendor (two vendors can both send "101").
            $table->string('bill_number', 40);
            $table->string('reference', 60)->nullable();
            $table->date('bill_date');
            $table->date('due_date');
            $table->foreignId('payment_term_id')->nullable()->constrained()->nullOnDelete();
            // Where the vendor supplies from; differs from the company's state → IGST.
            $table->foreignId('source_of_supply_id')->nullable()->constrained('states');
            $table->boolean('is_inter_state')->default(false);
            // False when the vendor cannot charge GST (unregistered, composition, overseas).
            $table->boolean('charges_tax')->default(true);
            $table->string('status', 20)->default('open');

            $table->string('vendor_name', 150);
            $table->string('vendor_gstin', 15)->nullable();
            $table->string('vendor_gst_treatment', 20);
            $table->text('billing_address')->nullable();

            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('cgst_total', 15, 2)->default(0);
            $table->decimal('sgst_total', 15, 2)->default(0);
            $table->decimal('igst_total', 15, 2)->default(0);
            $table->decimal('round_off', 6, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('amount_paid', 15, 2)->default(0);
            $table->decimal('balance_due', 15, 2)->default(0);

            $table->text('notes')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'contact_id', 'bill_number']);
            $table->index(['company_id', 'status', 'due_date']);
            $table->index(['company_id', 'bill_date']);
        });

        Schema::create('bill_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('hsn_sac', 8)->nullable();
            $table->string('unit', 30)->nullable();
            $table->decimal('quantity', 15, 3);
            $table->decimal('rate', 15, 2);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->string('tax_preference', 20);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('taxable_amount', 15, 2);
            $table->decimal('cgst_amount', 15, 2)->default(0);
            $table->decimal('sgst_amount', 15, 2)->default(0);
            $table->decimal('igst_amount', 15, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('vendor_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained();
            $table->string('payment_number', 40);
            $table->date('payment_date');
            $table->foreignId('payment_mode_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 100)->nullable();
            $table->decimal('amount', 15, 2);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'payment_number']);
            $table->index(['company_id', 'payment_date']);
        });

        Schema::create('vendor_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bill_id')->constrained();
            $table->decimal('amount', 15, 2);
            $table->timestamps();

            $table->unique(['vendor_payment_id', 'bill_id']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('expense_date');
            $table->foreignId('expense_category_id')->constrained();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('payment_mode_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 100)->nullable();
            $table->string('hsn_sac', 8)->nullable();
            // GST paid on the expense, worked out from the amount and rate entered.
            $table->boolean('amount_includes_tax')->default(true);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->boolean('is_inter_state')->default(false);
            $table->decimal('taxable_amount', 15, 2);
            $table->decimal('cgst_amount', 15, 2)->default(0);
            $table->decimal('sgst_amount', 15, 2)->default(0);
            $table->decimal('igst_amount', 15, 2)->default(0);
            $table->decimal('total', 15, 2);
            $table->text('notes')->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('receipt_name')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'expense_date']);
        });

        // Existing companies get the new numbering series and expense categories.
        $service = app(CompanyService::class);
        foreach (Company::all() as $company) {
            $service->createDefaultSeries($company);
            $service->createDefaultExpenseCategories($company);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('vendor_payment_allocations');
        Schema::dropIfExists('vendor_payments');
        Schema::dropIfExists('bill_items');
        Schema::dropIfExists('bills');
        Schema::dropIfExists('expense_categories');
    }
};
