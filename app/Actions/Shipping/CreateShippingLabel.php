<?php

namespace App\Actions\Shipping;

use App\Models\ShippingLabel;
use App\Models\User;
use App\Services\CheapestUspsRate;
use App\Services\EasyPostClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Validation\ValidationException;

class CreateShippingLabel
{
    public function __construct(
        private readonly EasyPostClient $easyPost,
        private readonly CheapestUspsRate $cheapestRate,
        private readonly EnsureLabelPdf $ensurePdf,
    ) {}

    /** @param array<string, mixed> $input */
    public function handle(User $user, array $input): ShippingLabel
    {
        $from = [...$input['from'], 'country' => 'US'];
        $to = [...$input['to'], 'country' => 'US'];
        $parcel = $input['parcel'];

        $shipment = $this->easyPost->createShipment([
            'from_address' => $from,
            'to_address' => $to,
            'parcel' => $parcel,
        ]);

        if (($shipment['mode'] ?? null) !== 'test') {
            throw ValidationException::withMessages([
                'shipping_label' => 'This EasyPost key did not create a test shipment. No label was purchased.',
            ]);
        }

        $rate = $this->cheapestRate->choose($shipment['rates'] ?? []);

        if ($rate === null || ! is_string($shipment['id'] ?? null)) {
            throw ValidationException::withMessages([
                'shipping_label' => 'No USPS rate is available for this package and address pair.',
            ]);
        }

        $label = $user->shippingLabels()->create([
            'easypost_shipment_id' => $shipment['id'],
            'easypost_rate_id' => $rate['id'],
            'status' => 'pending_purchase',
            'service' => $rate['service'],
            'rate_amount' => $rate['rate'],
            'currency' => 'USD',
            'from_address' => $from,
            'to_address' => $to,
            'parcel' => $parcel,
        ]);

        $bought = $this->easyPost->buyShipment($shipment['id'], $rate['id']);

        $label->update([
            'status' => 'purchased',
            'tracking_code' => $bought['tracking_code'] ?? null,
            'label_url' => $bought['postage_label']['label_url'] ?? null,
        ]);

        try {
            $this->ensurePdf->handle($label);
        } catch (ConnectionException|RequestException|\UnexpectedValueException) {
            // The purchase is confirmed and can be downloaded later without buying again.
        }

        return $label;
    }
}
