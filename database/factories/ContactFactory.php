<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\State;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    public function definition(): array
    {
        $state = State::where('gst_code', '29')->first();

        return [
            'type' => Contact::CUSTOMER,
            'contact_type' => 'business',
            'display_name' => fake()->company(),
            'email' => fake()->safeEmail(),
            'gst_treatment' => 'unregistered',
            'place_of_supply_id' => $state->id,
            'billing_country' => 'India',
            'shipping_country' => 'India',
            'opening_balance' => 0,
            'is_active' => true,
        ];
    }

    public function vendor(): static
    {
        return $this->state(['type' => Contact::VENDOR]);
    }
}
