<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        Product::create([
            'name' => 'Keyboard',
            'price' => 800,
            'available_quantity' => 20,
            'is_active' => true,
        ]);

        Product::create([
            'name' => 'Mouse',
            'price' => 500,
            'available_quantity' => 30,
            'is_active' => true,
        ]);

        Product::create([
            'name' => 'Monitor',
            'price' => 12000,
            'available_quantity' => 5,
            'is_active' => true,
        ]);

        Product::create([
            'name' => 'Old Laptop Bag',
            'price' => 1500,
            'available_quantity' => 10,
            'is_active' => false,
        ]);
    }
}
