<?php

namespace App\Support;

/**
 * Paid extras beyond free quotas (monthly invoice products).
 *
 * Standorte: 1 gratis · 2. = 10 CHF/Mt. · ab 3. = 5 CHF/Mt. je Standort
 * Fachbeiträge: 5 gratis · ab 6. = 5 CHF/Mt. je Beitrag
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
}
