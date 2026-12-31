<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'client_id' => Client::factory(),
            'title' => 'Invoice '.fake()->numerify('INV-####'),
            'date' => now()->toDateString(),
            'due_date' => now()->addDays(14)->toDateString(),
            'payment_date' => null,
            'notes' => null,
            'discount_percentage' => 0,
            'status' => 'pending',
            'company_name' => fake()->company(),
            'issuer_name' => fake()->name(),
            'issuer_title' => 'Director',
            'account_name' => fake()->company(),
            'account_number' => fake()->numerify('##########'),
            'invoice_footer' => 'Thank you for your business',
            'logo_path' => null,
            'signature_path' => null,
        ];
    }
}