<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RegionsTableSeeder::class,
            DistrictsTableSeeder::class,
            WardsTableSeeder::class,
            VillagesTableSeeder::class,
        ]);
    }
}
