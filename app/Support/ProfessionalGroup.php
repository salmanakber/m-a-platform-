<?php

namespace App\Support;

final class ProfessionalGroup
{
    public const MA_SPECIALIST = 'ma_specialist';

    public const JURIST = 'jurist';

    public const MARKTPLATZ = 'marktplatz';

    public const TREUHAND = 'treuhand';

    public const AD_INTERIM = 'ad_interim';

    public const INVESTOR = 'investor';

    public const OTHER = 'other';

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            self::MA_SPECIALIST => 'M&A-Spezialisten',
            self::JURIST => 'Juristen',
            self::MARKTPLATZ => 'Marktplätze',
            self::TREUHAND => 'Treuhand',
            self::AD_INTERIM => 'Ad Interim Nachfolge',
            self::INVESTOR => 'Investoren',
            self::OTHER => 'Weitere',
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::labels());
    }

    public static function label(string $key): string
    {
        return self::labels()[$key] ?? $key;
    }

    public static function isAdInterim(?string $key): bool
    {
        return $key === self::AD_INTERIM;
    }

    public static function isInvestor(?string $key): bool
    {
        return $key === self::INVESTOR;
    }

    /**
     * Groups shown on the Switzerland map.
     *
     * @return array<string, string>
     */
    public static function mapLabels(): array
    {
        return self::labels();
    }

    /**
     * Map pin / UI colors per professional group (high-contrast needles).
     *
     * @return array<string, string>
     */
    public static function colors(): array
    {
        return [
            self::MA_SPECIALIST => '#009DE1', // bright blue
            self::JURIST => '#0B6E4F', // forest green
            self::MARKTPLATZ => '#C2410C', // terracotta
            self::TREUHAND => '#7C3AED', // vivid violet
            self::AD_INTERIM => '#D97706', // amber
            self::INVESTOR => '#B45309', // investor amber
            self::OTHER => '#475569', // slate
        ];
    }

    public static function color(string $key): string
    {
        return self::colors()[$key] ?? self::colors()[self::MA_SPECIALIST];
    }
}
