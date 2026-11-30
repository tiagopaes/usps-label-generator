<?php

namespace Database\Factories;

use App\Models\ShippingLabel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShippingLabel>
 */
class ShippingLabelFactory extends Factory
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
            'easypost_shipment_id' => 'shp_'.fake()->unique()->uuid(),
            'easypost_rate_id' => 'rate_'.fake()->uuid(),
            'status' => 'purchased',
            'service' => 'GroundAdvantage',
            'rate_amount' => '8.20',
            'currency' => 'USD',
            'tracking_code' => 'EZ1000000001',
            'from_address' => ['name' => 'Sender', 'state' => 'CA', 'zip' => '94104'],
            'to_address' => ['name' => 'Recipient', 'state' => 'NY', 'zip' => '10001'],
            'parcel' => ['weight' => '16', 'length' => '12', 'width' => '9', 'height' => '3'],
            'label_url' => 'https://example.test/label.pdf',
        ];
    }
}
