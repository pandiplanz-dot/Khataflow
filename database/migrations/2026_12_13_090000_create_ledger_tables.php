<?php

use App\Models\Company;
use App\Services\CompanyService;
use App\Services\Ledger;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Double-entry bookkeeping: a chart of accounts per company, and journal entries whose lines
 * always balance. Documents (invoices, bills, payments…) post their own entries automatically;
 * manual journals cover everything else.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10)->nullable();
            $table->string('name', 100);
            $table->string('type', 20);
            $table->string('sub_type', 30);
            // Set on accounts the automatic postings rely on (receivable, sales, output_cgst…).
            $table->string('system_key', 30)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
            $table->unique(['company_id', 'code']);
            $table->unique(['company_id', 'system_key']);
            $table->index(['company_id', 'type']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('entry_date');
            // Only manual journals have their own number; automatic entries point at their document.
            $table->string('journal_number', 40)->nullable();
            $table->string('reference', 60)->nullable();
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('narration', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['source_type', 'source_id']);
            $table->unique(['company_id', 'journal_number']);
            $table->index(['company_id', 'entry_date']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // Accounts with postings cannot be deleted.
            $table->foreignId('account_id')->constrained();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->string('description', 255)->nullable();

            $table->index(['company_id', 'account_id']);
        });

        // Where each category's spending and each payment mode's money is booked.
        Schema::table('expense_categories', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable()->after('name')->constrained('accounts');
        });
        Schema::table('payment_modes', function (Blueprint $table) {
            $table->foreignId('account_id')->nullable()->after('name')->constrained('accounts');
        });

        $companies = app(CompanyService::class);
        $ledger = app(Ledger::class);
        foreach (Company::all() as $company) {
            $companies->createDefaultAccounts($company);
            $companies->createDefaultSeries($company);
            $ledger->rebuild($company);
        }
    }

    public function down(): void
    {
        Schema::table('payment_modes', fn (Blueprint $table) => $table->dropConstrainedForeignId('account_id'));
        Schema::table('expense_categories', fn (Blueprint $table) => $table->dropConstrainedForeignId('account_id'));
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
