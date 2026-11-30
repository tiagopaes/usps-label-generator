<?php

namespace App\Models;

use Database\Factories\ShippingLabelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed> $from_address
 * @property array<string, mixed> $to_address
 * @property array<string, mixed> $parcel
 */
#[Fillable([
    'user_id',
    'easypost_shipment_id',
    'easypost_rate_id',
    'status',
    'service',
    'rate_amount',
    'currency',
    'tracking_code',
    'from_address',
    'to_address',
    'parcel',
    'label_url',
    'label_path',
])]
class ShippingLabel extends Model
{
    /** @use HasFactory<ShippingLabelFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_address' => 'array',
            'to_address' => 'array',
            'parcel' => 'array',
            'rate_amount' => 'decimal:2',
        ];
    }
}
