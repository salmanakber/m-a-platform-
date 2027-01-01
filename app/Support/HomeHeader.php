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

    /** @return array<string, string> */
    public static function linkTargets(): array
    {
        return [
            'berater' => 'Startseite · M&A Begleiter',
            'investoren' => 'Startseite · Investoren',
            'treuhand' => 'Startseite · Treuhänder',
            'juristen' => 'Startseite · Juristen',
            'marktplaetze' => 'Startseite · Marktplätze',
            'ad-interim' => 'Startseite · Ad Interim',
            'events' => 'Anlässe',
            'directory' => 'Verzeichnis · alle Experten',
            'directory_ma_specialist' => 'Verzeichnis · M&A Begleiter',
            'directory_investor' => 'Verzeichnis · Investoren',
            'directory_treuhand' => 'Verzeichnis · Treuhänder',
            'directory_jurist' => 'Verzeichnis · Juristen',
            'directory_marktplatz' => 'Verzeichnis · Marktplätze',
            'directory_ad_interim' => 'Verzeichnis · Ad Interim',
            'none' => 'Kein Link',
            'custom' => 'Eigene URL',
        ];
    }

    /** @return list<array{label: string, target: string, url: string, gruppe: string}> */
    public static function defaultItems(): array
    {
        return [
            ['label' => 'M&A Begleiter', 'target' => 'berater', 'url' => '', 'gruppe' => ProfessionalGroup::MA_SPECIALIST],
            ['label' => 'Investoren', 'target' => 'investoren', 'url' => '', 'gruppe' => ProfessionalGroup::INVESTOR],
            ['label' => 'Treuhänder', 'target' => 'treuhand', 'url' => '', 'gruppe' => ProfessionalGroup::TREUHAND],
            ['label' => 'Juristen', 'target' => 'juristen', 'url' => '', 'gruppe' => ProfessionalGroup::JURIST],
            ['label' => 'Marktplätze', 'target' => 'marktplaetze', 'url' => '', 'gruppe' => ProfessionalGroup::MARKTPLATZ],
            ['label' => 'Anlässe', 'target' => 'events', 'url' => '', 'gruppe' => 'events'],
            ['label' => 'AD Interim mit Kaufabsichten', 'target' => 'ad-interim', 'url' => '', 'gruppe' => ProfessionalGroup::AD_INTERIM],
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

        $items = self::itemsFromStored((string) $out['finder_points']);
        $out['finder_items'] = $items;
        $out['finder_point_list'] = array_values(array_map(fn (array $item) => $item['label'], $items));
        $out['finder_dropdown'] = array_values(array_filter($items, fn (array $item) => ($item['gruppe'] ?? '') !== ''));

        return $out;
    }

    /**
     * @return list<array{label: string, target: string, url: string, gruppe: string, href: ?string}>
     */
    public static function itemsFromStored(string $raw): array
    {
        $raw = trim($raw);
        $decoded = $raw !== '' && str_starts_with($raw, '[') ? json_decode($raw, true) : null;
        $items = [];

        if (is_array($decoded)) {
            foreach ($decoded as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $label = trim((string) ($row['label'] ?? ''));
                if ($label === '') {
                    continue;
                }
                $target = (string) ($row['target'] ?? 'none');
                if (! array_key_exists($target, self::linkTargets())) {
                    $target = 'none';
                }
                $items[] = self::normalizeItem($label, $target, trim((string) ($row['url'] ?? '')));
            }
        } else {
            $defaultsByLabel = [];
            foreach (self::defaultItems() as $item) {
                $defaultsByLabel[mb_strtolower($item['label'])] = $item;
            }
            foreach (preg_split('/\r\n|\r|\n/', $raw) ?: [] as $line) {
                $label = trim((string) $line);
                if ($label === '') {
                    continue;
                }
                $known = $defaultsByLabel[mb_strtolower($label)] ?? null;
                $items[] = self::normalizeItem(
                    $label,
                    $known['target'] ?? 'none',
                    $known['url'] ?? ''
                );
            }
        }

        if ($items === []) {
            foreach (self::defaultItems() as $item) {
                $items[] = self::normalizeItem($item['label'], $item['target'], $item['url']);
            }
        }

        return $items;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public static function encodeItems(array $items): string
    {
        $clean = [];
        foreach ($items as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $target = (string) ($row['target'] ?? 'none');
            if (! array_key_exists($target, self::linkTargets())) {
                $target = 'none';
            }
            $clean[] = [
                'label' => $label,
                'target' => $target,
                'url' => trim((string) ($row['url'] ?? '')),
            ];
        }

        return json_encode($clean, JSON_UNESCAPED_UNICODE) ?: '[]';
    }

    /**
     * @return array{label: string, target: string, url: string, gruppe: string, href: ?string}
     */
    public static function normalizeItem(string $label, string $target, string $url = ''): array
    {
        return [
            'label' => $label,
            'target' => $target,
            'url' => $url,
            'gruppe' => self::gruppeForTarget($target),
            'href' => self::hrefForTarget($target, $url),
        ];
    }

    public static function hrefForTarget(string $target, string $url = ''): ?string
    {
        return match ($target) {
            'berater' => route('home').'#berater',
            'investoren' => route('home').'#investoren',
            'treuhand' => route('home').'#treuhand',
            'juristen' => route('home').'#juristen',
            'marktplaetze' => route('home').'#marktplaetze',
            'ad-interim' => route('home').'#ad-interim',
            'events' => route('events.index'),
            'directory' => route('directory.index'),
            'directory_ma_specialist' => route('directory.index', ['gruppe' => ProfessionalGroup::MA_SPECIALIST]),
            'directory_investor' => route('directory.index', ['gruppe' => ProfessionalGroup::INVESTOR]),
            'directory_treuhand' => route('directory.index', ['gruppe' => ProfessionalGroup::TREUHAND]),
            'directory_jurist' => route('directory.index', ['gruppe' => ProfessionalGroup::JURIST]),
            'directory_marktplatz' => route('directory.index', ['gruppe' => ProfessionalGroup::MARKTPLATZ]),
            'directory_ad_interim' => route('directory.index', ['gruppe' => ProfessionalGroup::AD_INTERIM]),
            'custom' => $url !== '' ? $url : null,
            default => null,
        };
    }

    public static function gruppeForTarget(string $target): string
    {
        return match ($target) {
            'berater', 'directory_ma_specialist' => ProfessionalGroup::MA_SPECIALIST,
            'investoren', 'directory_investor' => ProfessionalGroup::INVESTOR,
            'treuhand', 'directory_treuhand' => ProfessionalGroup::TREUHAND,
            'juristen', 'directory_jurist' => ProfessionalGroup::JURIST,
            'marktplaetze', 'directory_marktplatz' => ProfessionalGroup::MARKTPLATZ,
            'ad-interim', 'directory_ad_interim' => ProfessionalGroup::AD_INTERIM,
            'events' => 'events',
            default => '',
        };
    }
}
