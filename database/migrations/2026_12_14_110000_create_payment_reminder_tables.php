<?php

use App\Models\Company;
use App\Services\CompanyService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payment reminders: rules ("7 days after the due date") and a log of reminders sent, which
 * also stops the daily job sending the same reminder twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminder_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('days'); // negative = before the due date
            $table->string('subject', 200);
            $table->text('body');
            $table->boolean('is_active')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'days']);
        });

        Schema::create('invoice_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            // Null for a reminder sent by hand.
            $table->foreignId('reminder_rule_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sent_to', 255);
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');

            $table->unique(['invoice_id', 'reminder_rule_id']);
        });

        foreach (Company::all() as $company) {
            app(CompanyService::class)->createDefaultReminderRules($company);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_reminders');
        Schema::dropIfExists('reminder_rules');
    }
};
