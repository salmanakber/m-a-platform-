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

    /**
     * Public map pin. Ad Interim stays at canton level so the town is not revealed.
     *
     * @return array{0: float, 1: float}|null
     */
    public function publicMapCoordinates(): ?array
    {
        $this->loadMissing(['canton', 'expert']);

        if ($this->expert && $this->expert->hidesPublicAddress()) {
            if ($this->canton && $this->canton->latitude !== null && $this->canton->longitude !== null) {
                return [(float) $this->canton->latitude, (float) $this->canton->longitude];
            }

            return null;
        }

        $lat = $this->latitude !== null ? (float) $this->latitude : null;
        $lng = $this->longitude !== null ? (float) $this->longitude : null;

        if (($lat === null || $lng === null) && $this->canton) {
            $lat = $this->canton->latitude !== null ? (float) $this->canton->latitude : null;
            $lng = $this->canton->longitude !== null ? (float) $this->canton->longitude : null;
        }

        if ($lat === null || $lng === null) {
            return null;
        }

        return [$lat, $lng];
    }
}
