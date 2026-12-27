<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RegionsTableSeeder extends Seeder
{
    public function run(): void
    {
        $data = [
            [
                'id' => 1,
                'name' => 'Arusha',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 2,
                'name' => 'Dar es Salaam',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 3,
                'name' => 'Dodoma',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 4,
                'name' => 'Geita',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 5,
                'name' => 'Iringa',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 6,
                'name' => 'Kagera',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 7,
                'name' => 'Kaskazini Pemba',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 8,
                'name' => 'Kaskazini Unguja',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 9,
                'name' => 'Katavi',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 10,
                'name' => 'Kigoma',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 11,
                'name' => 'Kilimanjaro',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 12,
                'name' => 'Kusini Pemba',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 13,
                'name' => 'Kusini Unguja',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 14,
                'name' => 'Lindi',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 15,
                'name' => 'Manyara',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 16,
                'name' => 'Mara',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 17,
                'name' => 'Mbeya',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 18,
                'name' => 'Mjini Magharibi',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 19,
                'name' => 'Morogoro',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 20,
                'name' => 'Mtwara',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 21,
                'name' => 'Mwanza',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 22,
                'name' => 'Njombe',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 23,
                'name' => 'Pwani',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 24,
                'name' => 'Rukwa',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 25,
                'name' => 'Ruvuma',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 26,
                'name' => 'Shinyanga',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 27,
                'name' => 'Simiyu',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 28,
                'name' => 'Singida',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 29,
                'name' => 'Songwe',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 30,
                'name' => 'Tabora',
                'code' => null,
                'is_active' => true,
            ],
            [
                'id' => 31,
                'name' => 'Tanga',
                'code' => null,
                'is_active' => true,
            ],
        ];

        foreach (array_chunk($data, 100) as $chunk) {
            DB::table('regions')->upsert($chunk, ['id'], ['name',
                'code',
                'is_active']);
        }
    }
}
