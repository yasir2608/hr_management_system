<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with demo data: Northstar Studio and Lahore Labs, then the ten
     * demo companies. Never run this on a production database.
     */
    public function run(): void
    {
        $this->call(DemoSeeder::class);
        $this->call(MultiCompanySeeder::class);
    }
}
