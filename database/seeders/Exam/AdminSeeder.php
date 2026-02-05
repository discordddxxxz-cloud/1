<?php

namespace Database\Seeders\Exam;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['login' => 'admin'],
            [
                'name' => 'Admin',
                'lastname' => 'Admin',
                'middlename' => '',
                'tel' => '+70000000000',
                'email' => 'admin@example.com',
                'role' => 'admin',
                'password' => Hash::make('admin2025'),
            ]
        );
    }
}