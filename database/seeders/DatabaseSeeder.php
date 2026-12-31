<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed reference data only. Create the first admin with `php artisan hr:create-admin`.
     */
    public function run(): void
    {
        $this->call(FoundationSeeder::class);
    }
}
