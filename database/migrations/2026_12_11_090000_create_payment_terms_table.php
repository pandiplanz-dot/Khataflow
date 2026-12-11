<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 50);
            $table->unsignedSmallInteger('days');
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        // Give companies created before this migration the default terms.
        $now = now();
        foreach (DB::table('companies')->pluck('id') as $companyId) {
            foreach (config('khataflow.default_payment_terms') as $name => $days) {
                DB::table('payment_terms')->insert([
                    'company_id' => $companyId,
                    'name' => $name,
                    'days' => $days,
                    'is_default' => $name === config('khataflow.default_payment_term'),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_terms');
    }
};
