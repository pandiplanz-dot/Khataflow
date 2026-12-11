<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recurring invoice profiles: a template of lines plus a schedule. A daily job creates the
 * invoices that are due (see App\Services\RecurringInvoiceService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recurring_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->string('profile_name', 100);
            $table->unsignedSmallInteger('repeat_every')->default(1);
            $table->string('repeat_unit', 10); // week, month, year
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->date('next_run_date')->nullable();
            $table->date('last_run_date')->nullable();
            // How many invoices have been made; the next date is worked out from start_date with it,
            // so month-end dates do not drift (31 Jan → 28 Feb → 31 Mar).
            $table->unsignedInteger('occurrences')->default(0);
            $table->string('status', 12)->default('active'); // active, paused, stopped, completed
            $table->string('after_create', 10)->default('draft'); // draft, sent, email
            $table->foreignId('payment_term_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('place_of_supply_id')->nullable()->constrained('states');
            $table->decimal('total', 15, 2)->default(0); // per invoice, for the list
            $table->text('customer_notes')->nullable();
            $table->text('terms')->nullable();
            $table->string('last_error', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'profile_name']);
            $table->index(['status', 'next_run_date']);
        });

        Schema::create('recurring_invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recurring_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->string('hsn_sac', 8)->nullable();
            $table->decimal('quantity', 15, 3);
            $table->decimal('rate', 15, 2);
            $table->decimal('discount_percent', 5, 2)->default(0);
            $table->string('tax_preference', 20);
            $table->foreignId('tax_rate_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignId('recurring_invoice_id')->nullable()->after('contact_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropConstrainedForeignId('recurring_invoice_id'));
        Schema::dropIfExists('recurring_invoice_items');
        Schema::dropIfExists('recurring_invoices');
    }
};
