<?php

namespace Database\Factories;

use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A bare invoice row with totals but no lines. Feature tests create real invoices through
 * the HTTP endpoints; this is for dashboards and lists that only need the header figures.
 *
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'invoice_number' => 'INV-'.fake()->unique()->numerify('#####'),
            'invoice_date' => today(),
            'due_date' => today()->addDays(30),
            'status' => Invoice::SENT,
            'customer_name' => fake()->company(),
            'customer_gst_treatment' => 'unregistered',
            'subtotal' => 1000,
            'total' => 1000,
            'balance_due' => 1000,
        ];
    }
}
