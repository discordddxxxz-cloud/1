<?php

namespace Database\Seeders;

use App\Models\Tour;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {

// EXAM-SEED START
        $this->call(\Database\Seeders\Exam\AdminSeeder::class);
        if (class_exists(\Database\Seeders\Exam\CatalogSeeder::class)) {
            $this->call(\Database\Seeders\Exam\CatalogSeeder::class);
        }
        if (class_exists(\Database\Seeders\Exam\StatusSeeder::class)) {
            $this->call(\Database\Seeders\Exam\StatusSeeder::class);
        }
        return; // ✅ останавливаем старые сидеры ниже
// EXAM-SEED END

        // User::factory(10)->create();

        // User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);

        User::insert([
            "name" => "admin",
            "lastname" => "admin",
            "middlename" => "admin",
            "tel" => "89000792654",
            "login" => "admin",
            "email" => "admin",
            "role" => 'admin',
            "password" => Hash::make("administrator"),
        ]);

        Tour::insert([
            "title" => "Экскурсия 1",
            "date" => "2026-02-01",
            "cost" => 100,
            "image" => "/images/tour1.jpg",
        ]);

        Tour::insert([
            "title" => "Экскурсия 2",
            "date" => "2026-02-17",
            "cost" => 500,
            "image" => "/images/tour2.jpg",
        ]);

        Tour::insert([
            "title" => "Экскурсия 3",
            "date" => "2026-02-12",
            "cost" => 900,
            "image" => "/images/tour3.jpg",
        ]);

        Tour::insert([
            "title" => "Экскурсия 4",
            "date" => "2026-02-25",
            "cost" => 1100,
            "image" => "/images/tour4.jpg",
        ]);
    }
}
