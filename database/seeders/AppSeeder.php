<?php

declare(strict_types=1);

namespace Database\Seeders;

use Heritage\Database\Seeder;
use Ugarit\Artifacts\Geography\Database\Seeders\GeographyDatabaseSeeder;
use Ugarit\Artifacts\I18n\Database\Seeders\I18nDatabaseSeeder;
use Ugarit\Artifacts\L10n\Database\Seeders\L10nDatabaseSeeder;
use Ugarit\Artifacts\Users\Database\Seeders\UsersDatabaseSeeder;

/**
 * Class AppSeeder
 *
 * Master application seeder orchestrating modular domain artifact seeders
 * in strict dependency order: i18n -> l10n -> geography -> users.
 */
class AppSeeder extends Seeder
{
    /**
     * Seed the application's database with baseline domain artifact records.
     *
     * @return void
     */
    public function run(): void
    {
        // 1. Seed Internationalization (i18n) baseline languages
        $this->call(I18nDatabaseSeeder::class);

        // 2. Seed Localization (l10n) locales and multilingual language names
        $this->call(L10nDatabaseSeeder::class);

        // 3. Seed Geography hierarchy (countries, governorates, cities, districts, locations)
        $this->call(GeographyDatabaseSeeder::class);

        // 4. Seed Users domain baseline accounts
        $this->call(UsersDatabaseSeeder::class);
    }
}
