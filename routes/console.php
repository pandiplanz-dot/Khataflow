<?php

use App\Models\Company;
use App\Services\Ledger;
use App\Services\PermissionSyncer;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('khataflow:sync-permissions', function (PermissionSyncer $syncer) {
    $result = $syncer->sync();
    $this->info("Permissions synced: {$result['created']} added, {$result['removed']} removed. Admin roles updated.");
})->purpose('Sync permissions from config/khataflow.php and give Admin roles every permission');

Artisan::command('khataflow:rebuild-ledger {company? : Company id; all companies when left out}', function (Ledger $ledger) {
    $companies = Company::query()->when($this->argument('company'), fn ($q, $id) => $q->whereKey($id))->get();
    foreach ($companies as $company) {
        $count = $ledger->rebuild($company);
        $this->info("{$company->name}: {$count} documents posted.");
    }
})->purpose('Re-post every document to the ledger (journal entries are rebuilt from invoices, bills, payments and expenses)');
