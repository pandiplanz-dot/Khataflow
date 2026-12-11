<?php

namespace Database\Seeders;

use App\Services\PermissionSyncer;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    public function run(PermissionSyncer $syncer): void
    {
        $syncer->sync();
    }
}
