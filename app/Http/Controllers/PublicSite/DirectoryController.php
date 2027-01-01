<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Canton;
use App\Models\Event;
use App\Models\Expert;
use App\Models\Promotion;
use App\Support\EventStatus;
use App\Support\ExpertStatus;
use App\Support\ProfessionalGroup;
use App\Support\PromotionStatus;
use App\Support\SettingKey;
use App\Services\Settings\SettingsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DirectoryController extends Controller
{
    public function __construct(private SettingsService $settings)
    {
    }

    public function index(Request $request): View
    {
        $direction = $request->query('richtung');
        $ziel = strtolower(trim((string) $request->query('ziel', '')));
        $cantonCode = strtoupper(trim((string) $request->query('kanton', '')));
        $group = trim((string) $request->query('gruppe', ''));
        if ($group !== '' && ! in_array($group, ProfessionalGroup::all(), true)) {
            $group = '';
        }
        $gebiet = strtolower(trim((string) $request->query('gebiet', '')));
        if (! in_array($gebiet, ['schweiz', 'ausland'], true)) {
            $gebiet = '';
        }
        $q = trim((string) $request->query('q', ''));

        // Hero search objectives → directory filters
        if ($ziel === 'verkauf' || $ziel === 'verkaufen') {
            $direction = 'verkaufen';
        } elseif ($ziel === 'kauf' || $ziel === 'kaufen') {
            $direction = 'kaufen';
        } elseif ($ziel === 'bewertung' && $q === '') {
            $q = 'Bewertung';
        } elseif ($ziel === 'mbo' && $q === '') {
            $q = 'MBO';
        } elseif ($ziel === 'nachfolge' && $q === '') {
            $q = 'Nachfolge';
        }

        $promotedExpertIds = Promotion::query()
            ->where('status', PromotionStatus::ACTIVE)
            ->pluck('expert_id')
            ->unique();

        $base = Expert::query()
            ->where('status', ExpertStatus::APPROVED)
            ->where('is_public', true)
            ->with(['offices.canton']);

        if ($direction === 'kaufen') {
            $base->where('offers_buy', true);
        } elseif ($direction === 'verkaufen') {
            $base->where('offers_sell', true);
        }

        if ($group !== '') {
            $base->where('professional_group', $group);
        }

        if ($gebiet === 'ausland') {
            $base->whereIn('location_scope', ['abroad', 'both']);
        } elseif ($gebiet === 'schweiz') {
            $base->where(function ($scope) {
                $scope->whereNull('location_scope')
                    ->orWhereIn('location_scope', ['switzerland', 'canton', 'both']);
            });
        }

        if ($cantonCode !== '') {
            $chId = \App\Models\Canton::query()->where('code', 'CH')->value('id');
            $base->where(function ($outer) use ($cantonCode, $chId) {
                $outer->whereHas('offices.canton', fn ($c) => $c->where('code', $cantonCode));
                if ($chId) {
                    $outer->orWhere(function ($inv) use ($chId) {
                        $inv->where('professional_group', ProfessionalGroup::INVESTOR)
                            ->where('location_scope', '!=', 'abroad')
                            ->whereHas('offices', fn ($o) => $o->where('canton_id', $chId));
                    });
                }
            });
        }

        if ($q !== '') {
            $base->where(function ($inner) use ($q) {
                $inner->where(function ($visible) use ($q) {
                    $visible->where(function ($id) {
                        $id->where('professional_group', '!=', ProfessionalGroup::AD_INTERIM)
                            ->where(function ($inv) {
                                $inv->where('professional_group', '!=', ProfessionalGroup::INVESTOR)
                                    ->orWhere('public_name_visible', true);
                            });
                    })->where(function ($n) use ($q) {
                        $n->where('company_name', 'like', '%'.$q.'%')
                            ->orWhere('contact_person_name', 'like', '%'.$q.'%')
                            ->orWhere('contact_person_last_name', 'like', '%'.$q.'%');
                    });
                })
                    ->orWhere(function ($interim) use ($q) {
                        $interim->where('professional_group', ProfessionalGroup::AD_INTERIM)
                            ->where('contact_person_name', 'like', '%'.$q.'%');
                    })
                    ->orWhere('equity_capital', 'like', '%'.$q.'%')
                    ->orWhere('investor_search_region', 'like', '%'.$q.'%')
                    ->orWhere('investor_search_industry', 'like', '%'.$q.'%')
                    ->orWhere('investor_budget', 'like', '%'.$q.'%')
                    ->orWhere('description', 'like', '%'.$q.'%')
                    ->orWhere('services_text', 'like', '%'.$q.'%')
                    ->orWhereHas('offices', function ($o) use ($q) {
                        $o->whereHas('expert', fn ($e) => $e->whereNotIn('professional_group', [ProfessionalGroup::AD_INTERIM, ProfessionalGroup::INVESTOR]))
                            ->where(function ($addr) use ($q) {
                                $addr->where('city', 'like', '%'.$q.'%')
                                    ->orWhere('address_line', 'like', '%'.$q.'%')
                                    ->orWhere('postal_code', 'like', '%'.$q.'%');
                            });
                    })
                    ->orWhereHas('offices.canton', function ($c) use ($q) {
                        $c->where('name_de', 'like', '%'.$q.'%')
                            ->orWhere('code', 'like', '%'.$q.'%');
                    });
            });
        }

        $ids = $promotedExpertIds->values()->all();
        if (count($ids) > 0) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $base->orderByRaw('CASE WHEN id IN ('.$placeholders.') THEN 0 ELSE 1 END', $ids);
        }
        $base->orderBy('company_name');

        $experts = $base->clone()->paginate(12)->withQueryString();

        $mapExperts = $base->clone()
            ->limit(200)
            ->get();

        $cantons = Canton::query()
            ->orderBy('code')
            ->get()
            ->map(function (Canton $canton) {
                $canton->experts_count = Expert::query()
                    ->where('status', ExpertStatus::APPROVED)
                    ->where('is_public', true)
                    ->whereHas('offices', fn ($o) => $o->where('canton_id', $canton->id))
                    ->count();

                return $canton;
            });

        $totalPublic = Expert::query()
            ->where('status', ExpertStatus::APPROVED)
            ->where('is_public', true)
            ->count();

        return view('public.directory.index', [
            'experts' => $experts,
            'direction' => $direction,
            'cantonCode' => $cantonCode,
            'group' => $group,
            'gebiet' => $gebiet,
            'professionalGroups' => ProfessionalGroup::labels(),
            'q' => $q,
            'promotedExpertIds' => $promotedExpertIds->flip(),
            'cantons' => $cantons,
            'totalPublic' => $totalPublic,
            'mapMarkers' => $this->buildMarkers($mapExperts, $promotedExpertIds, $cantonCode),
            'mapsApiKey' => $this->settings->get(SettingKey::GOOGLE_MAPS_API_KEY),
            'suggestUrl' => route('map.suggest'),
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Expert>  $experts
     * @param  \Illuminate\Support\Collection<int, int>  $promotedIds
     * @return list<array<string, mixed>>
     */
    private function buildMarkers($experts, $promotedIds, string $cantonCode = ''): array
    {
        $markers = [];

        foreach ($experts as $expert) {
            foreach ($expert->offices as $office) {
                if (! $office->isBillingActive()) {
                    continue;
                }

                $coords = $office->publicMapCoordinates();
                if ($coords === null) {
                    continue;
                }
                [$lat, $lng] = $coords;

                $groupKey = $expert->professional_group ?: ProfessionalGroup::MA_SPECIALIST;

                $markers[] = [
                    'id' => 'office-'.$office->id,
                    'type' => 'expert',
                    'expert_id' => $expert->id,
                    'lat' => $lat,
                    'lng' => $lng,
                    'name' => $expert->isAdInterim()
                        ? $expert->interimListingLine()
                        : ($expert->isInvestor() ? $expert->investorListingLine() : $expert->company_name),
                    'initial' => mb_strtoupper(mb_substr($expert->publicDisplayName(), 0, 1)),
                    'logo' => ($expert->usesDiscreetPublicProfile() || ! $expert->logo_path) ? null : asset('storage/'.$expert->logo_path),
                    'logo_position' => $expert->logo_position ?: 'left',
                    'city' => $expert->hidesPublicAddress()
                        ? $expert->publicPlaceLabel()
                        : trim(($office->postal_code ?? '').' '.($office->city ?? '')),
                    'address' => $expert->hidesPublicAddress() ? '' : trim((string) ($office->address_line ?? '')),
                    'canton' => $office->canton->code ?? '',
                    'group' => $groupKey,
                    'group_label' => ProfessionalGroup::label($groupKey),
                    'color' => ProfessionalGroup::color($groupKey),
                    'url' => route('experts.show', $expert->slug),
                    'promoted' => $promotedIds->contains($expert->id),
                    'buy' => (bool) $expert->offers_buy,
                    'sell' => (bool) $expert->offers_sell,
                ];
            }
        }

        $events = Event::query()
            ->where('status', EventStatus::PUBLISHED)
            ->with('canton')
            ->orderBy('starts_on')
            ->limit(80)
            ->get();

        foreach ($events as $event) {
            $lat = $event->latitude !== null ? (float) $event->latitude : null;
            $lng = $event->longitude !== null ? (float) $event->longitude : null;
            if (($lat === null || $lng === null) && $event->canton) {
                $lat = $event->canton->latitude !== null ? (float) $event->canton->latitude : null;
                $lng = $event->canton->longitude !== null ? (float) $event->canton->longitude : null;
            }
            if ($lat === null || $lng === null) {
                continue;
            }
            $code = $event->canton->code ?? '';
            if ($cantonCode !== '' && $code !== '' && $code !== $cantonCode) {
                continue;
            }

            $markers[] = [
                'id' => 'event-'.$event->id,
                'type' => 'event',
                'expert_id' => $event->expert_id,
                'lat' => $lat,
                'lng' => $lng,
                'name' => $event->title,
                'initial' => 'E',
                'logo' => null,
                'city' => trim(($event->postal_code ?? '').' '.($event->city ?? '')),
                'address' => trim((string) ($event->location_name ?? $event->address_line ?? '')),
                'canton' => $code,
                'url' => route('events.show', $event->slug),
                'promoted' => false,
                'buy' => false,
                'sell' => false,
                'date' => $event->starts_on?->format('d.m.Y'),
                'event_type' => $event->event_type,
                'cta_label' => 'Event öffnen',
            ];
        }

        return $markers;
    }
}
