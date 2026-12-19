<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Admin\Database\Seeders\DemoAdminSeeder;
use Modules\Communication\Database\Seeders\DemoCommunicationSeeder;
use Modules\Core\Database\Seeders\DemoCoreSeeder;
use Modules\Finance\Database\Seeders\DemoFinanceSeeder;
use Modules\Orientation\Database\Seeders\DemoOrientationSeeder;
use Modules\Pedagogie\Database\Seeders\DemoPedagogieSeeder;

class DemoDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            DemoAdminSeeder::class,
            DemoPedagogieSeeder::class,
            DemoFinanceSeeder::class,
            DemoOrientationSeeder::class,
            DemoCommunicationSeeder::class,
            DemoCoreSeeder::class,
        ]);
    }
}
