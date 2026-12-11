<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10); // goods | service
            $table->string('name', 150);
            $table->string('sku', 50)->nullable();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('hsn_sac', 8)->nullable();
            $table->string('tax_preference', 20)->default('taxable');
            $table->foreignId('tax_rate_id')->nullable()->constrained()->nullOnDelete();

            $table->boolean('is_sellable')->default(true);
            $table->decimal('selling_price', 15, 2)->nullable();
            $table->text('sales_description')->nullable();

            $table->boolean('is_purchasable')->default(false);
            $table->decimal('purchase_price', 15, 2)->nullable();
            $table->text('purchase_description')->nullable();

            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'is_active', 'name']);
            $table->index(['company_id', 'sku']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
