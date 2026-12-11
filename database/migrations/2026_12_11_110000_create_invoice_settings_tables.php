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
        // Defaults printed on invoices, editable under Organization → Invoice settings.
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('round_off_total')->default(true)->after('fy_start_month');
            $table->text('invoice_terms')->nullable()->after('round_off_total');
            $table->text('invoice_notes')->nullable()->after('invoice_terms');
            $table->string('bank_name', 100)->nullable()->after('invoice_notes');
            $table->string('bank_account_name', 150)->nullable()->after('bank_name');
            $table->string('bank_account_number', 30)->nullable()->after('bank_account_name');
            $table->string('bank_ifsc', 11)->nullable()->after('bank_account_number');
            $table->string('upi_id', 100)->nullable()->after('bank_ifsc');
        });

        Schema::create('document_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // invoice | payment
            $table->string('prefix', 20)->default('');
            $table->unsignedTinyInteger('padding')->default(4);
            $table->boolean('reset_yearly')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'type']);
        });

        // Last number used per series and period ("2026-27", or "all" when numbers never reset).
        Schema::create('document_counters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('period', 10);
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'type', 'period']);
        });

        Schema::create('payment_modes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        $service = app(CompanyService::class);
        foreach (Company::all() as $company) {
            $service->createDefaultSeries($company);
            $service->createDefaultPaymentModes($company);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_modes');
        Schema::dropIfExists('document_counters');
        Schema::dropIfExists('document_series');
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['round_off_total', 'invoice_terms', 'invoice_notes', 'bank_name', 'bank_account_name', 'bank_account_number', 'bank_ifsc', 'upi_id']);
        });
    }
};
