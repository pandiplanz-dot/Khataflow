<?php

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
