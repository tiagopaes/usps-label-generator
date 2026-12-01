<?php

namespace App\Models;

use Database\Factories\ShippingLabelAttemptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'idempotency_key', 'request_hash', 'shipping_label_id', 'status'])]
class ShippingLabelAttempt extends Model
{
    /** @use HasFactory<ShippingLabelAttemptFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<ShippingLabel, $this> */
    public function shippingLabel(): BelongsTo
    {
        return $this->belongsTo(ShippingLabel::class);
    }
}
