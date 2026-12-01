<?php

namespace Database\Factories;

use App\Models\ShippingLabelAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShippingLabelAttempt>
 */
class ShippingLabelAttemptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'idempotency_key' => fake()->uuid(),
            'request_hash' => hash('sha256', 'shipping label request'),
            'status' => 'processing',
        ];
    }
}
