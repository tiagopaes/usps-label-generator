<?php

use App\Services\CheapestUspsRate;

test('selects the cheapest USPS rate in USD from mixed carriers', function () {
    $rates = [
        ['id' => 'rate_ups', 'carrier' => 'UPS', 'currency' => 'USD', 'rate' => '2.00', 'service' => 'Ground'],
        ['id' => 'rate_priority', 'carrier' => 'USPS', 'currency' => 'USD', 'rate' => '12.40', 'service' => 'Priority'],
        ['id' => 'rate_ground', 'carrier' => 'USPS', 'currency' => 'USD', 'rate' => '8.20', 'service' => 'GroundAdvantage'],
    ];

    expect((new CheapestUspsRate)->choose($rates)['id'])->toBe('rate_ground');
});

test('keeps the first USPS rate when prices tie', function () {
    $rates = [
        ['id' => 'rate_first', 'carrier' => 'USPS', 'currency' => 'USD', 'rate' => '8.20', 'service' => 'GroundAdvantage'],
        ['id' => 'rate_second', 'carrier' => 'USPS', 'currency' => 'USD', 'rate' => '8.20', 'service' => 'GroundAdvantage'],
    ];

    expect((new CheapestUspsRate)->choose($rates)['id'])->toBe('rate_first');
});

test('ignores empty foreign currency and malformed rates', function () {
    $selector = new CheapestUspsRate;

    expect($selector->choose([]))->toBeNull()
        ->and($selector->choose([
            ['id' => 'rate_eur', 'carrier' => 'USPS', 'currency' => 'EUR', 'rate' => '8.20', 'service' => 'GroundAdvantage'],
            ['id' => 'rate_bad', 'carrier' => 'USPS', 'currency' => 'USD', 'rate' => '8.2oops', 'service' => 'GroundAdvantage'],
            ['id' => 'rate_zero', 'carrier' => 'USPS', 'currency' => 'USD', 'rate' => '0.00', 'service' => 'GroundAdvantage'],
        ]))->toBeNull();
});
