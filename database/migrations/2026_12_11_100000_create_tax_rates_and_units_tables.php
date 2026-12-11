<?php

use App\Models\Company;
use App\Services\CompanyService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->decimal('rate', 5, 2);
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
            $table->unique(['company_id', 'rate']);
        });

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 30);
            $table->char('uqc', 3);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        // Give companies created before this migration the default tax rates and units.
        $service = app(CompanyService::class);
        foreach (Company::all() as $company) {
            $service->createDefaultTaxRates($company);
            $service->createDefaultUnits($company);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
        Schema::dropIfExists('tax_rates');
    }
};
