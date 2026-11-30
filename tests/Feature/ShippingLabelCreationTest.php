<?php

use App\Models\ShippingLabel;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

function validShippingLabelInput(): array
{
    return [
        'from' => ['name' => 'Sender', 'street1' => '1 Market St', 'city' => 'San Francisco', 'state' => 'CA', 'zip' => '94105'],
        'to' => ['name' => 'Recipient', 'street1' => '350 5th Ave', 'city' => 'New York', 'state' => 'NY', 'zip' => '10118'],
        'parcel' => ['weight' => '16', 'length' => '12', 'width' => '9', 'height' => '3'],
    ];
}

function fakeShipment(array $overrides = []): array
{
    return array_replace([
        'id' => 'shp_test_123',
        'mode' => 'test',
        'rates' => [
            ['id' => 'rate_ups', 'carrier' => 'UPS', 'currency' => 'USD', 'rate' => '4.00', 'service' => 'Ground'],
            ['id' => 'rate_usps', 'carrier' => 'USPS', 'currency' => 'USD', 'rate' => '8.20', 'service' => 'GroundAdvantage'],
        ],
    ], $overrides);
}

beforeEach(function () {
    config()->set('services.easypost.key', 'EZTK_fake_test_key');
    Http::preventStrayRequests();
    Storage::fake('local');
});

test('guests cannot create a label', function () {
    Http::fake();

    $this->post(route('shipping-labels.store'), validShippingLabelInput())->assertRedirect(route('login'));

    Http::assertNothingSent();
});

test('limits repeated label submissions from one account', function () {
    Http::fake();
    $this->actingAs(User::factory()->create());

    for ($attempt = 0; $attempt < 10; $attempt++) {
        $this->post(route('shipping-labels.store'), [])->assertSessionHasErrors(['from', 'to', 'parcel']);
    }

    $this->post(route('shipping-labels.store'), [])->assertStatus(429);
    Http::assertNothingSent();
});

test('rejects non-US states, malformed ZIPs, and nonpositive parcel measurements', function () {
    Http::fake();
    $input = validShippingLabelInput();
    $input['from']['state'] = 'ON';
    $input['to']['zip'] = 'ABC';
    $input['parcel']['weight'] = '0';

    $this->actingAs(User::factory()->create())
        ->post(route('shipping-labels.store'), $input)
        ->assertSessionHasErrors(['from.state', 'to.zip', 'parcel.weight']);

    Http::assertNothingSent();
});

test('ignores a forged country and always sends US addresses', function () {
    Http::fake([
        'https://api.easypost.com/v2/shipments' => Http::response(fakeShipment()),
        'https://api.easypost.com/v2/shipments/shp_test_123/buy' => Http::response([
            'id' => 'shp_test_123', 'mode' => 'test', 'tracking_code' => 'EZ123',
            'postage_label' => ['label_url' => 'https://example.test/label.pdf'],
        ]),
        'https://example.test/label.pdf' => Http::response('%PDF-1.4 example bytes'),
    ]);
    $input = validShippingLabelInput();
    $input['from']['country'] = 'CA';
    $input['to']['country'] = 'CA';

    $this->actingAs(User::factory()->create())
        ->post(route('shipping-labels.store'), $input)
        ->assertRedirect(route('dashboard'));

    Http::assertSent(fn ($request) => $request->url() === 'https://api.easypost.com/v2/shipments'
        && $request['shipment']['from_address']['country'] === 'US'
        && $request['shipment']['to_address']['country'] === 'US');
});

test('buys the cheapest USPS rate and saves an owned purchase', function () {
    Http::fake([
        'https://api.easypost.com/v2/shipments' => Http::response(fakeShipment(), 201),
        'https://api.easypost.com/v2/shipments/shp_test_123/buy' => Http::response([
            'id' => 'shp_test_123', 'mode' => 'test', 'tracking_code' => 'EZ123',
            'postage_label' => ['label_url' => 'https://example.test/label.pdf'],
        ]),
        'https://example.test/label.pdf' => Http::response('%PDF-1.4 example bytes'),
    ]);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('shipping-labels.store'), validShippingLabelInput())
        ->assertRedirect(route('dashboard'));

    $label = ShippingLabel::sole();
    expect($label->user_id)->toBe($user->id)
        ->and($label->status)->toBe('ready')
        ->and($label->easypost_shipment_id)->toBe('shp_test_123')
        ->and($label->easypost_rate_id)->toBe('rate_usps')
        ->and($label->service)->toBe('GroundAdvantage')
        ->and($label->rate_amount)->toBe('8.20');
    Http::assertSent(fn ($request) => $request->url() === 'https://api.easypost.com/v2/shipments/shp_test_123/buy'
        && $request['rate']['id'] === 'rate_usps');
});

test('never buys a production shipment', function () {
    Http::fake(['https://api.easypost.com/v2/shipments' => Http::response(fakeShipment(['mode' => 'production']))]);

    $this->actingAs(User::factory()->create())
        ->post(route('shipping-labels.store'), validShippingLabelInput())
        ->assertSessionHasErrors('shipping_label');

    $this->assertDatabaseCount('shipping_labels', 0);
    Http::assertSentCount(1);
});

test('a PDF download failure preserves a purchased label for later recovery', function () {
    Http::fake([
        'https://api.easypost.com/v2/shipments' => Http::response(fakeShipment()),
        'https://api.easypost.com/v2/shipments/shp_test_123/buy' => Http::response([
            'id' => 'shp_test_123', 'mode' => 'test', 'tracking_code' => 'EZ123',
            'postage_label' => ['label_url' => 'https://example.test/label.pdf'],
        ]),
        'https://example.test/label.pdf' => Http::response('unavailable', 503),
    ]);

    $this->actingAs(User::factory()->create())
        ->post(route('shipping-labels.store'), validShippingLabelInput())
        ->assertRedirect(route('dashboard'));

    $label = ShippingLabel::sole();
    expect($label->status)->toBe('purchased')
        ->and($label->label_url)->toBe('https://example.test/label.pdf')
        ->and($label->label_path)->toBeNull();
});

test('does not buy when no eligible USPS rate exists', function () {
    Http::fake(['https://api.easypost.com/v2/shipments' => Http::response(fakeShipment([
        'rates' => [['id' => 'rate_ups', 'carrier' => 'UPS', 'currency' => 'USD', 'rate' => '4.00', 'service' => 'Ground']],
    ]))]);

    $this->actingAs(User::factory()->create())
        ->post(route('shipping-labels.store'), validShippingLabelInput())
        ->assertSessionHasErrors('shipping_label');

    $this->assertDatabaseCount('shipping_labels', 0);
    Http::assertSentCount(1);
});

test('provider errors show safe feedback without leaking credentials', function () {
    Http::fake(['https://api.easypost.com/v2/shipments' => Http::response(['error' => 'secret EZTK_fake_test_key'], 422)]);

    $response = $this->actingAs(User::factory()->create())
        ->post(route('shipping-labels.store'), validShippingLabelInput());

    $response->assertSessionHasErrors('shipping_label');
    expect(json_encode(session('errors')->all()))->not->toContain('EZTK_fake_test_key');
    $this->assertDatabaseCount('shipping_labels', 0);
});

test('a failed buy keeps a pending record and is never retried automatically', function () {
    $buyAttempts = 0;
    Http::fake([
        'https://api.easypost.com/v2/shipments' => Http::response(fakeShipment()),
        'https://api.easypost.com/v2/shipments/shp_test_123/buy' => function () use (&$buyAttempts) {
            $buyAttempts++;

            throw new ConnectionException('timeout');
        },
    ]);

    $this->actingAs(User::factory()->create())
        ->post(route('shipping-labels.store'), validShippingLabelInput())
        ->assertSessionHasErrors('shipping_label');

    $label = ShippingLabel::sole();
    expect($label->status)->toBe('pending_purchase')
        ->and($label->easypost_shipment_id)->toBe('shp_test_123');
    expect($buyAttempts)->toBe(1);
});
