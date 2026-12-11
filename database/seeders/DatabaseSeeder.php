<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Uruchomienie: php artisan db:seed
 *
 * Można uruchamiać wielokrotnie. Menu i restauracje są za każdym razem tworzone od nowa,
 * a konta i złożone zamówienia zostają.
 */
class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * @return void
     */
    public function run()
    {
        $this->call([
            FoodHallSeeder::class,
            MenuSeeder::class,
        ]);
    }
}
