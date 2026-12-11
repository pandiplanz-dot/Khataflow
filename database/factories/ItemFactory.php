<?php

namespace Database\Factories;

use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'type' => Item::GOODS,
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'hsn_sac' => '8471',
            'tax_preference' => 'exempt',
            'is_sellable' => true,
            'selling_price' => 1000,
            'is_purchasable' => false,
            'is_active' => true,
        ];
    }
}
