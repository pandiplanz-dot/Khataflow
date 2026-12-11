<?php

use App\Models\Company;
use App\Services\CompanyService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales documents around the invoice: estimates (quotes) before it, credit notes after it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained();
            $table->string('estimate_number', 40);
            $table->string('reference', 60)->nullable();
            $table->date('estimate_date');
            $table->date('expiry_date');
            $table->foreignId('place_of_supply_id')->nullable()->constrained('states');
            $table->boolean('is_inter_state')->default(false);
            $table->boolean('charges_tax')->default(true);
            $table->string('status', 20)->default('draft');

            $table->string('customer_name', 150);
            $table->string('customer_gstin', 15)->nullable();
            $table->string('customer_gst_treatment', 20);
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();

            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('cgst_total', 15, 2)->default(0);
            $table->decimal('sgst_total', 15, 2)->default(0);
            $table->decimal('igst_total', 15, 2)->default(0);
            $table->decimal('round_off', 6, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);

            $table->text('customer_notes')->nullable();
            $table->text('terms')->nullable();
            // The invoice this estimate was converted into.
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'estimate_number']);
            $table->index(['company_id', 'status']);
        });

        Schema::create('estimate_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('estimate_id')->constrained()->cascadeOnDelete();
            $this->lineColumns($table);
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained();
            // GST requires a credit note to name the invoice it adjusts.
            $table->foreignId('invoice_id')->constrained();
            $table->string('credit_note_number', 40);
            $table->date('credit_note_date');
            $table->string('reason', 40);
            // Copied from the invoice: a credit note follows the invoice's tax treatment.
            $table->foreignId('place_of_supply_id')->nullable()->constrained('states');
            $table->boolean('is_inter_state')->default(false);
            $table->boolean('charges_tax')->default(true);

            $table->string('customer_name', 150);
            $table->string('customer_gstin', 15)->nullable();
            $table->string('customer_gst_treatment', 20);
            $table->text('billing_address')->nullable();
            $table->text('shipping_address')->nullable();

            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('cgst_total', 15, 2)->default(0);
            $table->decimal('sgst_total', 15, 2)->default(0);
            $table->decimal('igst_total', 15, 2)->default(0);
            $table->decimal('round_off', 6, 2)->default(0);
            $table->decimal('total', 15, 2)->default(0);

            $table->text('customer_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'credit_note_number']);
            $table->index(['company_id', 'credit_note_date']);
        });

        Schema::create('credit_note_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
            $this->lineColumns($table);
        });

        // Credit notes reduce what the customer owes, separately from payments received.
        Schema::table('invoices', function (Blueprint $table) {
            $table->decimal('credits_applied', 15, 2)->default(0)->after('amount_paid');
        });

        $service = app(CompanyService::class);
        foreach (Company::all() as $company) {
            $service->createDefaultSeries($company);
        }
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('credits_applied'));
        Schema::dropIfExists('credit_note_items');
        Schema::dropIfExists('credit_notes');
        Schema::dropIfExists('estimate_items');
        Schema::dropIfExists('estimates');
    }

    /** The same line snapshot as invoice_items. */
    private function lineColumns(Blueprint $table): void
    {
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
    }
};
