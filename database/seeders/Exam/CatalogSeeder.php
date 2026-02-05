<?php

namespace Database\Seeders\Exam;

use Illuminate\Database\Seeder;
use App\Models\Furniture;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        Furniture::query()->delete();
        Furniture::insert(array (
  0 => 
  array (
    'title' => 'Табурет',
    'price' => 500,
  ),
  1 => 
  array (
    'title' => 'Стул',
    'price' => 1500,
  ),
  2 => 
  array (
    'title' => 'Кресло',
    'price' => 3000,
  ),
  3 => 
  array (
    'title' => 'Диван',
    'price' => 10000,
  ),
));
    }
}