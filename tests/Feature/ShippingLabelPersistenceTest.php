<?php

use App\Models\ShippingLabel;
use App\Models\User;

test('a label belongs to its user and is deleted with that user', function () {
    $user = User::factory()->create();
    $label = ShippingLabel::factory()->for($user)->create();

    expect($user->shippingLabels()->first()->id)->toBe($label->id);

    $user->delete();

    $this->assertDatabaseMissing('shipping_labels', ['id' => $label->id]);
});

test('address and parcel snapshots round-trip as arrays', function () {
    $from = ['name' => 'Sender', 'state' => 'CA', 'zip' => '94104'];
    $to = ['name' => 'Recipient', 'state' => 'NY', 'zip' => '10001'];
    $parcel = ['weight' => '16', 'length' => '12', 'width' => '9', 'height' => '3'];

    $label = ShippingLabel::factory()->create([
        'from_address' => $from,
        'to_address' => $to,
        'parcel' => $parcel,
    ]);

    expect($label->fresh()->from_address)->toEqual($from)
        ->and($label->fresh()->to_address)->toEqual($to)
        ->and($label->fresh()->parcel)->toEqual($parcel);
});
