<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Reference data every install needs. Safe to run more than once.
     */
    public function run(): void
    {
        $this->call([
            StateSeeder::class,
            PermissionSeeder::class,
        ]);
    }
}
