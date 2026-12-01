<?php

declare(strict_types=1);

namespace Database\Seeders;

use Heritage\Database\Console\Seeds\WithoutModelEvents;
use Heritage\Database\Seeder;

/**
 * Root database seeder for the Ugarit application.
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database via the modular AppSeeder orchestrator.
     *
     * @return void
     */
    public function run(): void
    {
        // Invoke modular domain artifact seeders in dependency order
        $this->call(AppSeeder::class);
    }
}
