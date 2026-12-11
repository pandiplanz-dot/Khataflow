<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customers and vendors share one table: same fields, told apart by "type".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // customer | vendor
            $table->string('contact_type', 12)->default('business'); // business | individual

            $table->string('display_name', 150);
            $table->string('company_name', 150)->nullable();
            $table->string('contact_person', 100)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();

            // GST
            $table->string('gst_treatment', 20); // keys of config('khataflow.gst_treatments')
            $table->string('gstin', 15)->nullable();
            $table->string('pan', 10)->nullable();
            // Where the supply is delivered. Compared with the company's state to pick IGST vs CGST + SGST.
            $table->foreignId('place_of_supply_id')->nullable()->constrained('states');

            foreach (['billing', 'shipping'] as $prefix) {
                $table->string("{$prefix}_address_line1")->nullable();
                $table->string("{$prefix}_address_line2")->nullable();
                $table->string("{$prefix}_city", 100)->nullable();
                $table->foreignId("{$prefix}_state_id")->nullable()->constrained('states');
                $table->string("{$prefix}_pincode", 10)->nullable();
                $table->string("{$prefix}_country", 60)->default('India');
            }

            $table->foreignId('payment_term_id')->nullable()->constrained('payment_terms')->nullOnDelete();
            // Amount owed before KhataFlow was used: receivable for customers, payable for vendors.
            $table->decimal('opening_balance', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'type', 'is_active']);
            $table->index(['company_id', 'type', 'display_name']);
            $table->index(['company_id', 'gstin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contacts');
    }
};
