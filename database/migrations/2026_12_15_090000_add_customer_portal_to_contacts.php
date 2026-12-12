<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer portal: each customer can get a private link. The token is looked up by its
 * SHA-256 hash and also kept encrypted, so staff can copy the link again later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->char('portal_token_hash', 64)->nullable()->unique()->after('notes');
            $table->text('portal_token')->nullable()->after('portal_token_hash');
            $table->timestamp('portal_enabled_at')->nullable()->after('portal_token');
            $table->timestamp('portal_last_viewed_at')->nullable()->after('portal_enabled_at');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', fn (Blueprint $table) => $table->dropColumn(['portal_token_hash', 'portal_token', 'portal_enabled_at', 'portal_last_viewed_at']));
    }
};
