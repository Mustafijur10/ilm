<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RoleSeeder::class, CatalogSeeder::class, ContentSeeder::class, AcademySeeder::class, ConsultancySeeder::class]);
    }
}
