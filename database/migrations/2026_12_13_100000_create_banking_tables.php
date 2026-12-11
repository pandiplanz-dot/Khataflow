<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bank reconciliation: statement lines imported from the bank's CSV are matched one-to-one
 * with journal lines posted to the bank account in the books.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounts', function (Blueprint $table) {
            $table->string('bank_name', 100)->nullable()->after('description');
            $table->string('bank_account_number', 30)->nullable()->after('bank_name');
            $table->string('bank_ifsc', 11)->nullable()->after('bank_account_number');
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->cascadeOnDelete();
            $table->date('txn_date');
            $table->string('description', 255);
            $table->string('reference', 60)->nullable();
            // Money in is positive, money out is negative.
            $table->decimal('amount', 15, 2);
            $table->decimal('balance', 15, 2)->nullable();
            // The books' side of a matched line. One statement line matches one journal line.
            $table->foreignId('journal_line_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->timestamp('ignored_at')->nullable();
            // Stops the same statement row being imported twice.
            $table->string('fingerprint', 64);
            $table->string('import_batch', 36);
            $table->timestamps();

            $table->unique(['account_id', 'fingerprint']);
            $table->index(['account_id', 'txn_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_lines');
        Schema::table('accounts', fn (Blueprint $table) => $table->dropColumn(['bank_name', 'bank_account_number', 'bank_ifsc']));
    }
};
