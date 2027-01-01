<?php

namespace App\Console\Commands;

use App\Models\Canton;
use App\Models\Expert;
use App\Models\ExpertOffice;
use App\Models\User;
use App\Support\ExpertStatus;
use App\Support\ProfessionalGroup;
use App\Support\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use ZipArchive;

class ImportInvestorsCommand extends Command
{
    protected $signature = 'import:investors
                            {--file= : Absolute path to the xlsx file}
                            {--dry-run : Parse only, do not write}';

    protected $description = 'Import Investoren / Kaufinteressenten from the CRM spreadsheet (yellow search fields public, names hidden)';

    public function handle(): int
    {
        $file = (string) ($this->option('file') ?: '');
        if ($file === '') {
            foreach ([
                storage_path('app/imports/Investoren und Kaufinteressenten.xlsx'),
                storage_path('app/imports/investoren.xlsx'),
                '/Users/macbook/Downloads/Investoren und Kaufinteressenten.xlsx',
            ] as $candidate) {
                if (is_file($candidate)) {
                    $file = $candidate;
                    break;
                }
            }
        }
        if ($file === '' || ! is_file($file)) {
            $this->error('File not found.');

            return self::FAILURE;
        }

        $rows = $this->parseWorkbook($file);
        $this->info('Parsed '.count($rows).' investor rows.');

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, &$created, &$updated, &$skipped) {
            foreach ($rows as $row) {
                $result = $this->upsert($row);
                if ($result === 'created') {
                    $created++;
                } elseif ($result === 'updated') {
                    $updated++;
                } else {
                    $skipped++;
                }
            }
        });

        $this->info("Created {$created}, updated {$updated}, skipped {$skipped}.");

        return self::SUCCESS;
    }

    /**
     * @return list<array<string, string>>
     */
    private function parseWorkbook(string $file): array
    {
        $zip = new ZipArchive;
        if ($zip->open($file) !== true) {
            throw new \RuntimeException('Could not open spreadsheet.');
        }

        $shared = $this->sharedStrings($zip);
        $sheets = [
            'xl/worksheets/sheet1.xml' => 'Investoren mit Suche',
            'xl/worksheets/sheet2.xml' => 'Interesse an Einzelmandat',
            'xl/worksheets/sheet3.xml' => 'Vermittler',
        ];
        $out = [];

        foreach ($sheets as $path => $sheetName) {
            $xml = $zip->getFromName($path);
            if ($xml === false) {
                continue;
            }
            $grid = $this->sheetGrid($xml, $shared);
            foreach ($grid as $rowNum => $cols) {
                if ((int) $rowNum === 1) {
                    continue;
                }
                $name = trim((string) ($cols['A'] ?? ''));
                $firma = trim((string) ($cols['B'] ?? ''));
                $region = trim((string) ($cols['C'] ?? ''));
                $industry = trim((string) ($cols['D'] ?? ''));
                $budget = trim((string) ($cols['E'] ?? ''));
                $email = trim((string) ($cols['F'] ?? ''));
                $phone = trim((string) ($cols['G'] ?? ''));
                $address = trim((string) ($cols['H'] ?? ''));
                if ($name === '' && $firma === '' && $region === '' && $industry === '' && $budget === '') {
                    continue;
                }
                $out[] = [
                    'sheet' => $sheetName,
                    'row' => (string) $rowNum,
                    'name' => $name,
                    'firma' => $firma,
                    'region' => $region,
                    'industry' => $industry,
                    'budget' => $budget,
                    'email' => $email,
                    'phone' => $phone,
                    'address' => $address,
                ];
            }
        }

        $zip->close();

        return $out;
    }

    /** @return list<string> */
    private function sharedStrings(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');
        if ($xml === false) {
            return [];
        }
        $doc = new \SimpleXMLElement($xml);
        $doc->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $strings = [];
        foreach ($doc->si as $si) {
            $text = '';
            if (isset($si->t)) {
                $text .= (string) $si->t;
            }
            foreach ($si->r as $run) {
                $text .= (string) $run->t;
            }
            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @param  list<string>  $shared
     * @return array<int, array<string, string>>
     */
    private function sheetGrid(string $xml, array $shared): array
    {
        $doc = new \SimpleXMLElement($xml);
        $grid = [];
        foreach ($doc->sheetData->row as $row) {
            $r = (int) $row['r'];
            foreach ($row->c as $cell) {
                $ref = (string) $cell['r'];
                if (! preg_match('/^([A-Z]+)/', $ref, $m)) {
                    continue;
                }
                $col = $m[1];
                $type = (string) $cell['t'];
                $value = '';
                if ($type === 's') {
                    $idx = (int) $cell->v;
                    $value = $shared[$idx] ?? '';
                } elseif ($type === 'inlineStr') {
                    $value = (string) ($cell->is->t ?? '');
                } else {
                    $value = (string) ($cell->v ?? '');
                }
                $grid[$r][$col] = $value;
            }
        }

        return $grid;
    }

    /** @param  array<string, string>  $row */
    private function upsert(array $row): string
    {
        $fingerprint = sha1($row['sheet'].'|'.$row['row'].'|'.$row['email'].'|'.$row['name'].'|'.$row['firma']);
        $existing = Expert::withTrashed()->where('import_fingerprint', $fingerprint)->first();

        [$first, $last] = $this->splitName($row['name']);
        $company = $row['firma'] !== '' ? $row['firma'] : ($row['name'] !== '' ? $row['name'] : 'Investor');
        $email = $this->primaryEmail($row['email'], $fingerprint);
        $scope = $this->locationScope($row['region'], $row['address']);
        $cantonCodes = $this->cantonCodes($row['region'], $row['address'], $scope);

        $payload = [
            'user_id' => $this->importOwnerUserId(),
            'company_name' => $company,
            'email' => $email,
            'phone' => $row['phone'] !== '' ? Str::limit($row['phone'], 50, '') : null,
            'contact_person_name' => $first,
            'contact_person_last_name' => $last,
            'professional_group' => ProfessionalGroup::INVESTOR,
            'status' => ExpertStatus::APPROVED,
            'is_public' => true,
            'public_name_visible' => false,
            'offers_buy' => true,
            'offers_sell' => false,
            'investor_search_region' => $row['region'] !== '' ? $row['region'] : null,
            'investor_search_industry' => $row['industry'] !== '' ? $row['industry'] : null,
            'investor_budget' => $row['budget'] !== '' ? $row['budget'] : null,
            'location_scope' => $scope,
            'imported_from' => 'investoren-excel',
            'import_fingerprint' => $fingerprint,
            'crawl_enabled' => false,
            'description' => null,
            'services_text' => null,
        ];

        if ($existing) {
            $existing->fill($payload);
            $existing->save();
            $this->syncOffices($existing, $cantonCodes, $scope, $row['region']);

            return 'updated';
        }

        $payload['slug'] = $this->uniqueSlug($fingerprint);
        $expert = Expert::query()->create($payload);
        $this->syncOffices($expert, $cantonCodes, $scope, $row['region']);

        return 'created';
    }

    /** @return array{0: ?string, 1: ?string} */
    private function splitName(string $name): array
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? '');
        if ($name === '') {
            return [null, null];
        }
        $name = preg_replace('/\s*(und|\/)\s*.+$/iu', '', $name) ?? $name;
        $parts = preg_split('/\s+/', $name) ?: [];
        $first = $parts[0] ?? null;
        $last = count($parts) > 1 ? $parts[count($parts) - 1] : null;

        return [$first, $last];
    }

    private function primaryEmail(string $email, string $fingerprint): string
    {
        $email = trim(explode(';', $email)[0] ?? '');
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email;
        }

        return 'investor-'.$fingerprint.'@import.nachfolge-experten.local';
    }

    private function uniqueSlug(string $fingerprint): string
    {
        $base = 'investor-'.substr($fingerprint, 0, 12);
        $slug = $base;
        $i = 2;
        while (Expert::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    private function locationScope(string $region, string $address): string
    {
        $hay = mb_strtolower($region.' '.$address);
        $swiss = (bool) preg_match('/schweiz|deutschschweiz|zentralschweiz|ostschweiz|mittelland|tessin|graubünden|zürich|bern|basel|luzern|aargau|zug|thurgau|st\.?\s*gallen|solothurn|waadt|wallis|genf|jura|uri|schwyz|nidwalden|obwalden|glarus|schaffhausen|appenzell|\bdach\b/u', $hay);
        $abroad = (bool) preg_match('/\bdach\b|deutschland|österreich|europa|usa|asien|international|cee|türkei|hamburg|münchen|düsseldorf|frankfurt|wien|luxemburg|\bde-|\(de\)|weinheim/u', $hay);

        if ($swiss && $abroad) {
            return 'both';
        }
        if ($abroad && ! $swiss) {
            return 'abroad';
        }

        return $this->cantonCodes($region, $address, 'switzerland') === ['CH'] ? 'switzerland' : 'canton';
    }

    /**
     * @return list<string>
     */
    private function cantonCodes(string $region, string $address, string $scope): array
    {
        if ($scope === 'abroad') {
            return ['CH'];
        }

        $hay = mb_strtolower($region);
        $map = [
            'zürich' => 'ZH', 'winterthur' => 'ZH', 'bern' => 'BE', 'biel' => 'BE', 'luzern' => 'LU',
            'uri' => 'UR', 'schwyz' => 'SZ', 'obwalden' => 'OW', 'nidwalden' => 'NW', 'glarus' => 'GL',
            'zug' => 'ZG', 'freiburg' => 'FR', 'solothurn' => 'SO', 'basel-stadt' => 'BS', 'basel' => 'BS',
            'basel-landschaft' => 'BL', 'baselland' => 'BL', 'schaffhausen' => 'SH',
            'appenzell ausserrhoden' => 'AR', 'appenzell innerrhoden' => 'AI', 'st. gallen' => 'SG',
            'st gallen' => 'SG', 'graubünden' => 'GR', 'aargau' => 'AG', 'thurgau' => 'TG',
            'tessin' => 'TI', 'waadt' => 'VD', 'wallis' => 'VS', 'neuenburg' => 'NE', 'jura' => 'JU',
            'genf' => 'GE',
        ];
        $found = [];
        foreach ($map as $needle => $code) {
            if ($hay !== '' && str_contains($hay, $needle)) {
                $found[$code] = $code;
            }
        }
        if (preg_match_all('/\b(zh|be|lu|ur|sz|ow|nw|gl|zg|fr|so|bs|bl|sh|ar|ai|sg|gr|ag|tg|ti|vd|vs|ne|ju|ge)\b/i', $region, $m)) {
            foreach ($m[1] as $code) {
                $found[strtoupper($code)] = strtoupper($code);
            }
        }
        if (str_contains($hay, 'zentralschweiz')) {
            foreach (['LU', 'UR', 'SZ', 'OW', 'NW', 'ZG'] as $code) {
                $found[$code] = $code;
            }
        }
        if (str_contains($hay, 'ostschweiz')) {
            foreach (['SG', 'TG', 'AR', 'AI', 'GR', 'SH', 'GL'] as $code) {
                $found[$code] = $code;
            }
        }
        if (str_contains($hay, 'espace mittelland') || str_contains($hay, 'mittelland')) {
            foreach (['BE', 'SO', 'FR', 'NE', 'JU'] as $code) {
                $found[$code] = $code;
            }
        }

        if ($found === []) {
            $addr = mb_strtolower($address);
            foreach ($map as $needle => $code) {
                if ($addr !== '' && str_contains($addr, $needle)) {
                    $found[$code] = $code;
                    break;
                }
            }
        }

        return $found !== [] ? array_values($found) : ['CH'];
    }

    private function importOwnerUserId(): int
    {
        $user = User::query()->firstOrCreate(
            ['email' => 'import@nachfolge-experten.local'],
            [
                'name' => 'Import',
                'password' => Hash::make(Str::random(40)),
                'role' => Role::EXPERT,
                'is_active' => false,
            ]
        );

        return (int) $user->id;
    }

    /** @param  list<string>  $cantonCodes */
    private function syncOffices(Expert $expert, array $cantonCodes, string $scope, string $region): void
    {
        $expert->offices()->delete();
        $place = $scope === 'abroad' ? 'Ausland' : ($region !== '' ? Str::limit($region, 80, '') : 'Schweiz');

        foreach (array_values($cantonCodes) as $index => $code) {
            $canton = Canton::query()->where('code', $code)->first()
                ?? Canton::query()->where('code', 'CH')->first();
            if (! $canton) {
                continue;
            }
            ExpertOffice::query()->create([
                'expert_id' => $expert->id,
                'label' => 'Suchgebiet',
                'address_line' => '—',
                'postal_code' => '0000',
                'city' => $place,
                'canton_id' => $canton->id,
                'latitude' => $canton->latitude,
                'longitude' => $canton->longitude,
                'is_primary' => $index === 0,
                'sort_order' => $index,
                'is_complimentary' => true,
                'billing_status' => ExpertOffice::BILLING_ACTIVE,
            ]);
        }
    }
}
