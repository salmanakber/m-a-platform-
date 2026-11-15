<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExpertOffice extends Model
{
    public const BILLING_ACTIVE = 'active';

    public const BILLING_PENDING = 'pending_payment';

    protected $fillable = [
        'expert_id',
        'label',
        'address_line',
        'postal_code',
        'city',
        'canton_id',
        'region_id',
        'latitude',
        'longitude',
        'is_primary',
        'sort_order',
        'is_complimentary',
        'billing_status',
        'invoice_id',
    ];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'is_primary' => 'boolean',
        'sort_order' => 'integer',
        'is_complimentary' => 'boolean',
    ];

    public function expert(): BelongsTo
    {
        return $this->belongsTo(Expert::class);
    }

    public function canton(): BelongsTo
    {
        return $this->belongsTo(Canton::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function isBillingActive(): bool
    {
        return ($this->billing_status ?: self::BILLING_ACTIVE) === self::BILLING_ACTIVE;
    }
}
