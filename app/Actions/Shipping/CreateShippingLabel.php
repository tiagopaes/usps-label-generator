<?php

namespace App\Actions\Shipping;

use App\Models\ShippingLabel;
use App\Models\User;
use App\Services\CheapestUspsRate;
use App\Services\EasyPostClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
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
        $addressFields = ['name', 'street1', 'street2', 'city', 'state', 'zip'];
        $from = [...Arr::only($input['from'], $addressFields), 'country' => 'US'];
        $to = [...Arr::only($input['to'], $addressFields), 'country' => 'US'];
        $parcel = Arr::only($input['parcel'], ['weight', 'length', 'width', 'height']);
        $requestHash = hash('sha256', json_encode(Arr::sortRecursive([
            'from' => $from,
            'to' => $to,
            'parcel' => $parcel,
        ]), JSON_THROW_ON_ERROR));

        $attempt = $user->shippingLabelAttempts()->createOrFirst(
            ['idempotency_key' => $input['idempotency_key']],
            ['request_hash' => $requestHash, 'status' => 'processing'],
        );

        if (! $attempt->wasRecentlyCreated) {
            if (! hash_equals($attempt->request_hash, $requestHash)) {
                throw ValidationException::withMessages([
                    'shipping_label' => 'This label request key was already used with different shipment details.',
                ]);
            }

            if ($attempt->status === 'completed' && $attempt->shippingLabel !== null) {
                return $attempt->shippingLabel;
            }

            throw ValidationException::withMessages([
                'shipping_label' => 'This label request is already processing or needs review. No new purchase was attempted.',
            ]);
        }

        try {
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

            $label = DB::transaction(function () use ($user, $shipment, $rate, $from, $to, $parcel, $attempt): ShippingLabel {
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

                $attempt->update(['shipping_label_id' => $label->id, 'status' => 'pending_purchase']);

                return $label;
            });
        } catch (ValidationException $exception) {
            $attempt->update(['status' => 'failed']);

            throw $exception;
        } catch (ConnectionException|RequestException $exception) {
            $attempt->update(['status' => 'creation_unknown']);

            throw $exception;
        }

        $bought = $this->easyPost->buyShipment($shipment['id'], $rate['id']);

        DB::transaction(function () use ($label, $attempt, $bought): void {
            $label->update([
                'status' => 'purchased',
                'tracking_code' => $bought['tracking_code'] ?? null,
                'label_url' => $bought['postage_label']['label_url'] ?? null,
            ]);
            $attempt->update(['status' => 'completed']);
        });

        try {
            $this->ensurePdf->handle($label);
        } catch (ConnectionException|RequestException|\UnexpectedValueException) {
            // The purchase is confirmed and can be downloaded later without buying again.
        }

        return $label;
    }
}
