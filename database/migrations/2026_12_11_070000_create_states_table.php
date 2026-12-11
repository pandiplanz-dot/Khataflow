<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('states', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            // Two-digit GST state code, e.g. "33" for Tamil Nadu. It is the first two characters of a GSTIN.
            $table->char('gst_code', 2)->unique();
            $table->boolean('is_union_territory')->default(false);
            $table->boolean('is_active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('states');
    }
};
