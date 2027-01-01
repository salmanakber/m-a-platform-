<?php

namespace App\Support;

use App\Services\Settings\SettingsService;

final class HomeHeader
{
    /** @return array<string, string> */
    public static function defaults(): array
    {
        return [
            'eyebrow' => 'Die Plattform für Nachfolgeregelung 🇨🇭',
            'title_line_1' => 'Ihr Lebenswerk.',
            'title_line_2' => 'In neuen, guten Händen.',
            'lead' => 'Ein Unternehmensverkauf ist mehr als eine Transaktion — wir verbinden Sie mit geprüften Experten, die den Weg diskret und menschlich begleiten.',
            'finder_eyebrow' => 'Die Plattform für Nachfolgeregelung 🇨🇭',
            'finder_title' => 'Hier finden Sie alle Experten im Bereich Unternehmensnachfolge',
            'finder_points' => "M&A Begleiter\nInvestoren\nTreuhänder\nJuristen\nMarktplätze\nAnlässe\nAD Interim mit Kaufabsichten",
            'finder_hint' => 'Kanton und Ziel wählen — wir zeigen geprüfte Experten im Verzeichnis.',
            'seo_title' => 'Nachfolgeregelung Schweiz — nachfolge-experten.ch',
            'seo_description' => 'Die Plattform für Nachfolgeregelung in der Schweiz: M&A-Begleiter, Investoren, Treuhänder, Juristen, Marktplätze, Anlässe und Ad Interim mit Kaufabsicht.',
        ];
    }

    /** @return array<string, mixed> */
    public static function resolve(?SettingsService $settings = null): array
    {
        $settings ??= app(SettingsService::class);
        $defaults = self::defaults();
        $out = [];
        foreach ($defaults as $key => $default) {
            $out[$key] = $settings->get(SettingKey::homeHeader($key), $default) ?: $default;
        }
        $out['finder_point_list'] = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $out['finder_points']) ?: [])));

        return $out;
    }
}
