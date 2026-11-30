<?php

use App\Services\EasyPostClient;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config()->set('services.easypost.key', 'EZTK_fake_test_key');
    Http::preventStrayRequests();
});

test('creates a US shipment requesting a PDF label', function () {
    Http::fake(['https://api.easypost.com/v2/shipments' => Http::response(['id' => 'shp_123', 'mode' => 'test'], 201)]);

    $shipment = (new EasyPostClient)->createShipment([
        'from_address' => ['country' => 'US', 'zip' => '94104'],
        'to_address' => ['country' => 'US', 'zip' => '10001'],
        'parcel' => ['weight' => '16', 'length' => '12', 'width' => '9', 'height' => '3'],
    ]);

    expect($shipment['id'])->toBe('shp_123');
    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://api.easypost.com/v2/shipments'
        && $request['shipment']['from_address']['country'] === 'US'
        && $request['shipment']['to_address']['country'] === 'US'
        && $request['shipment']['options']['label_format'] === 'PDF'
        && $request->hasHeader('Authorization'));
});

test('buys a shipment with its selected rate id exactly once', function () {
    Http::fake(['https://api.easypost.com/v2/shipments/shp_123/buy' => Http::response(['id' => 'shp_123', 'postage_label' => ['label_url' => 'https://example.test/label.pdf']])]);

    (new EasyPostClient)->buyShipment('shp_123', 'rate_456');

    Http::assertSentCount(1);
    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://api.easypost.com/v2/shipments/shp_123/buy'
        && $request['rate']['id'] === 'rate_456');
});

test('throws on an unsuccessful provider response', function () {
    Http::fake(['https://api.easypost.com/v2/shipments' => Http::response(['error' => ['message' => 'Invalid address']], 422)]);

    expect(fn () => (new EasyPostClient)->createShipment([]))->toThrow(RequestException::class);
});

test('stops reading a PDF response after the 10 MB limit', function () {
    Http::fake(['https://example.test/large.pdf' => Http::response('%PDF-'.str_repeat('x', 10 * 1024 * 1024))]);

    expect(fn () => (new EasyPostClient)->downloadPdf('https://example.test/large.pdf'))
        ->toThrow(UnexpectedValueException::class);
});
