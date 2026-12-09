<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Safe to run in production and on every deploy: each seeder only creates
 * its account when it is missing and never overwrites an existing one.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            TestUserSeeder::class,
            AdminSeeder::class,
        ]);
    }
}
