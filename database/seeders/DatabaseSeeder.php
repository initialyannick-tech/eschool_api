<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Admin\Database\Seeders\AdminDatabaseSeeder;
use Modules\Core\Database\Seeders\CoreDatabaseSeeder;
use Modules\Parametre\Database\Seeders\ParametreDatabaseSeeder;
use Modules\Pedagogie\Database\Seeders\PedagogieDatabaseSeeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            AdminDatabaseSeeder::class,
            ParametreDatabaseSeeder::class,
            PedagogieDatabaseSeeder::class,
            CoreDatabaseSeeder::class,
        ]);
    }
}
