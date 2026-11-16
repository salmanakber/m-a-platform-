<?php

namespace App\Support;

use App\Models\InvoiceProduct;

/**
 * Paid extras beyond free quotas (monthly invoice products).
 *
 * Standorte: 1 gratis · 2. = 10 CHF/Mt. · ab 3. = 5 CHF/Mt. je Standort
 * Fachbeiträge: 5 gratis · ab 6. = 5 CHF/Mt. je Beitrag
 *
 * Flow when over quota:
 * - Create monthly invoice for the matching SKU
 * - Standort stays pending_payment (not on public map) until paid
 * - Fachbeitrag stays draft until paid, then auto-publishes
 * - Existing over-quota items are grandfathered (no back-billing)
 */
final class AddOnQuota
{
    public const OFFICE_FREE = 1;

    public const ARTICLE_FREE = 5;

    public const OFFICE_SKU_SECOND = 'office-extra-2';

    public const OFFICE_SKU_EXTRA = 'office-extra';

    public const ARTICLE_SKU_EXTRA = 'article-extra';

    public const BILLING_ACTIVE = 'active';

    public const BILLING_PENDING = 'pending_payment';

    /**
     * @return array{sku: string, label: string, price: float}|null  null = free
     */
    public static function officeChargeForCount(int $nextCount): ?array
    {
        if ($nextCount <= self::OFFICE_FREE) {
            return null;
        }
        if ($nextCount === 2) {
            return [
                'sku' => self::OFFICE_SKU_SECOND,
                'label' => '2. Standort',
                'price' => 10.0,
            ];
        }

        return [
            'sku' => self::OFFICE_SKU_EXTRA,
            'label' => $nextCount.'. Standort',
            'price' => 5.0,
        ];
    }

    /**
     * @return array{sku: string, label: string, price: float}|null  null = free
     */
    public static function articleChargeForCount(int $nextCount): ?array
    {
        if ($nextCount <= self::ARTICLE_FREE) {
            return null;
        }

        return [
            'sku' => self::ARTICLE_SKU_EXTRA,
            'label' => $nextCount.'. Fachbeitrag',
            'price' => 5.0,
        ];
    }

    /**
     * Ensure the invoice product exists (auto-heal missing seed/migration rows).
     */
    public static function ensureProduct(string $sku): InvoiceProduct
    {
        $catalog = [
            self::OFFICE_SKU_SECOND => [
                'name' => '2. Standort',
                'description' => 'Zweiter Standort — 10 CHF / Monat.',
                'unit_price' => 10,
                'sort_order' => 190,
            ],
            self::OFFICE_SKU_EXTRA => [
                'name' => 'Zusätzlicher Standort (ab 3.)',
                'description' => 'Jeder weitere Standort ab dem 3. — 5 CHF / Monat.',
                'unit_price' => 5,
                'sort_order' => 191,
            ],
            self::ARTICLE_SKU_EXTRA => [
                'name' => 'Zusätzlicher Fachbeitrag (ab 6.)',
                'description' => 'Die ersten 5 Fachbeiträge sind gratis. Jeder weitere — 5 CHF / Monat.',
                'unit_price' => 5,
                'sort_order' => 192,
            ],
        ];

        if (! isset($catalog[$sku])) {
            throw new \InvalidArgumentException('Unknown add-on SKU: '.$sku);
        }

        $meta = $catalog[$sku];

        return InvoiceProduct::query()->updateOrCreate(
            ['sku' => $sku],
            [
                'name' => $meta['name'],
                'description' => $meta['description'],
                'unit_price' => $meta['unit_price'],
                'currency' => 'CHF',
                'billing_period' => 'monthly',
                'is_active' => true,
                'sort_order' => $meta['sort_order'],
            ]
        );
    }
}
