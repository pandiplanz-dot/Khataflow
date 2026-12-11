<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        $state = State::where('gst_code', '33')->first() ?? State::first();

        return [
            'name' => fake()->company(),
            'email' => fake()->companyEmail(),
            'phone' => '98'.fake()->numerify('########'),
            'address_line1' => fake()->streetAddress(),
            'city' => 'Chennai',
            'state_id' => $state->id,
            'pincode' => '600001',
            'currency' => 'INR',
            'fy_start_month' => 4,
        ];
    }
}
