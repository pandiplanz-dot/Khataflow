<?php

namespace App\Providers;

use App\Observers\LedgerObserver;
use App\Services\AuditLog;
use App\Services\Ledger;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(AuditLog::class);
    }

    public function boot(): void
    {
        // Short, stable names for journal_entries.source_type instead of PHP class names.
        Relation::morphMap(Ledger::SOURCES);

        foreach (Ledger::SOURCES as $model) {
            $model::observe(LedgerObserver::class);
        }
    }
}
