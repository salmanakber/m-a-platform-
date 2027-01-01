<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Canton;
use App\Models\Event;
use App\Models\Expert;
use App\Models\ExpertVideo;
use App\Models\Ranking;
use App\Services\Ranking\RankingService;
use App\Services\Settings\SettingsService;
use App\Support\ArticleStatus;
use App\Support\EventStatus;
use App\Support\ExpertStatus;
use App\Support\ProfessionalGroup;
use App\Support\HomeHeader;
use App\Support\SettingKey;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __construct(
        private RankingService $rankings,
        private SettingsService $settings
    ) {
    }

    public function index(Request $request): View
    {
        $heroMatches = $this->rankings->heroMatches();
        $heroMatch = $heroMatches->first();
        $nationalTop = $this->rankings->nationalTop5();
        $articleTopRankings = $this->rankings->articleTop3();

        $cantonCode = strtoupper(trim((string) $request->query('kanton', '')));
        $cantons = Canton::query()->orderBy('name_de')->get();
        $selectedCanton = $cantonCode !== ''
            ? $cantons->first(fn (Canton $c) => $c->code === $cantonCode)
            : ($cantons->firstWhere('code', 'ZH') ?? $cantons->first());

        $cantonTop = $selectedCanton
            ? $this->rankings->cantonTop3((int) $selectedCanton->id)
            : collect();

        $groupCountsByCanton = Expert::query()
            ->selectRaw('expert_offices.canton_id, experts.professional_group, COUNT(DISTINCT experts.id) as experts_count')
            ->join('expert_offices', 'expert_offices.expert_id', '=', 'experts.id')
            ->where('experts.status', ExpertStatus::APPROVED)
            ->where('experts.is_public', true)
            ->where('experts.professional_group', '!=', ProfessionalGroup::MARKTPLATZ)
            ->groupBy('expert_offices.canton_id', 'experts.professional_group')
            ->get();

        $countsByCanton = [];
        $breakdownByCanton = [];
        foreach ($groupCountsByCanton as $row) {
            $cid = (int) $row->canton_id;
            $countsByCanton[$cid] = ($countsByCanton[$cid] ?? 0) + (int) $row->experts_count;
            $breakdownByCanton[$cid][$row->professional_group] = (int) $row->experts_count;
        }

        $cantonTiles = $cantons->map(fn (Canton $canton) => [
            'code' => $canton->code,
            'name' => $canton->name_de,
            'count' => (int) ($countsByCanton[$canton->id] ?? 0),
            'selected' => $selectedCanton && (int) $selectedCanton->id === (int) $canton->id,
        ]);

        $selectedBreakdown = $selectedCanton
            ? ($breakdownByCanton[$selectedCanton->id] ?? [])
            : [];
        $selectedCantonStats = [
            'total' => (int) ($selectedCanton ? ($countsByCanton[$selectedCanton->id] ?? 0) : 0),
            'ma' => (int) ($selectedBreakdown[ProfessionalGroup::MA_SPECIALIST] ?? 0),
            'jurist' => (int) ($selectedBreakdown[ProfessionalGroup::JURIST] ?? 0),
            'other' => (int) ($selectedBreakdown[ProfessionalGroup::OTHER] ?? 0),
        ];

        $marktplatzRankings = $this->rankings->nationalTop5(ProfessionalGroup::MARKTPLATZ);
        if ($marktplatzRankings->isEmpty()) {
            $marktplatzRankings = Expert::query()
                ->where('status', ExpertStatus::APPROVED)
                ->where('is_public', true)
                ->where('professional_group', ProfessionalGroup::MARKTPLATZ)
                ->with('offices.canton')
                ->orderBy('company_name')
                ->limit(5)
                ->get()
                ->values()
                ->map(function (Expert $expert, int $index) {
                    $row = new Ranking(['position' => $index + 1]);
                    $row->setRelation('expert', $expert);

                    return $row;
                });
        }

        $juristRankings = $this->groupHomeRankings(ProfessionalGroup::JURIST);
        $treuhandRankings = $this->groupHomeRankings(ProfessionalGroup::TREUHAND);
        $adInterimRankings = $this->groupHomeRankings(ProfessionalGroup::AD_INTERIM);
        $beraterRankings = $this->groupHomeRankings(ProfessionalGroup::MA_SPECIALIST);
        $investorRankings = $this->groupHomeRankings(ProfessionalGroup::INVESTOR, ['switzerland', 'canton', 'both']);
        $investorAbroadRankings = $this->groupHomeRankings(ProfessionalGroup::INVESTOR, ['abroad', 'both']);
        $cantonInvestorRankings = $selectedCanton
            ? $this->cantonInvestorRankings((int) $selectedCanton->id)
            : collect();

        $articleTopIds = $articleTopRankings->pluck('article_id')->filter()->all();

        $fachGroups = ArticleCategory::query()->orderBy('sort_order')->orderBy('name_de')->get();
        $fachGroupTops = $fachGroups->map(function (ArticleCategory $category) {
            $ranked = $this->rankings->articleTop3((int) $category->id);
            $cards = $this->articleCardsFromRankings($ranked);
            if ($cards->isEmpty()) {
                $fallback = Article::query()
                    ->where('status', ArticleStatus::PUBLISHED)
                    ->where('category_id', $category->id)
                    ->orderByDesc('published_at')
                    ->limit(6)
                    ->get();
                $cards = $fallback->values()->map(function (Article $article, int $index) {
                    $pos = $index + 1;

                    return [
                        'position' => $pos,
                        'n' => str_pad((string) $pos, 2, '0', STR_PAD_LEFT),
                        'title' => $article->title,
                        'url' => route('blog.show', $article->slug),
                        'excerpt' => Str::limit(strip_tags((string) ($article->excerpt ?: $article->body)), 120),
                        'date' => optional($article->published_at)->format('d.m.Y'),
                    ];
                });
            }

            return [
                'category' => $category,
                'cards' => $cards,
                'url' => route('blog.index', ['gruppe' => $category->slug]),
            ];
        })->filter(fn (array $group) => $group['cards']->isNotEmpty())->values();

        $articleCarousel = Article::query()
            ->where('status', ArticleStatus::PUBLISHED)
            ->when($articleTopIds !== [], fn ($q) => $q->whereNotIn('id', $articleTopIds))
            ->orderByDesc('published_at')
            ->limit(10)
            ->get();

        $upcomingEvents = Event::query()
            ->where('status', EventStatus::PUBLISHED)
            ->where(function ($q) {
                $q->whereNull('starts_on')->orWhereDate('starts_on', '>=', now()->toDateString());
            })
            ->with(['expert', 'canton'])
            ->orderByRaw('CASE WHEN is_top_event = 1 THEN 0 ELSE 1 END')
            ->orderBy('starts_on')
            ->limit(8)
            ->get();

        $approvedPublic = Expert::query()
            ->where('status', ExpertStatus::APPROVED)
            ->where('is_public', true);

        $cantonsCovered = Expert::query()
            ->where('status', ExpertStatus::APPROVED)
            ->where('is_public', true)
            ->where('professional_group', '!=', ProfessionalGroup::MARKTPLATZ)
            ->join('expert_offices', 'expert_offices.expert_id', '=', 'experts.id')
            ->whereNotNull('expert_offices.canton_id')
            ->distinct()
            ->pluck('expert_offices.canton_id')
            ->unique()
            ->count();

        $dealsSum = (int) (clone $approvedPublic)->sum('public_deals_count');
        $ratingAvg = Expert::query()->whereNotNull('public_rating')->avg('public_rating');

        $stats = [
            'experts' => (clone $approvedPublic)->count(),
            'deals' => $dealsSum > 0 ? $dealsSum : null,
            'rating' => $ratingAvg !== null ? round((float) $ratingAvg, 1) : null,
            'cantons_covered' => $cantonsCovered,
        ];

        // Public period badge: prefer real date window, never free-text admin notes like "Testing".
        $periodSource = $heroMatch ?: $nationalTop->first();
        if ($periodSource && $periodSource->starts_on) {
            $periodLabel = $periodSource->starts_on->format('m.Y');
            if ($periodSource->ends_on) {
                $periodLabel .= '–'.$periodSource->ends_on->format('m.Y');
            }
        } else {
            $periodLabel = now()->format('m.Y');
        }

        $nationalCards = $this->expertCardsFromRankings($nationalTop);
        $bannerCards = $this->expertCardsFromRankings($heroMatches)->take(3)->values();
        $heroCard = $bannerCards->first();
        $nationalContactRemark = $this->rankings->nationalContactRemark()
            ?: 'Platz frei — melden Sie sich bei uns für eine Top-Position auf nachfolge-experten.ch.';

        $homeVideos = ExpertVideo::query()
            ->where('status', ExpertVideo::STATUS_ACTIVE)
            ->with(['expert' => function ($q) {
                $q->where('status', ExpertStatus::APPROVED)->where('is_public', true);
            }])
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->filter(fn (ExpertVideo $v) => $v->expert !== null)
            ->take(6)
            ->values()
            ->map(function (ExpertVideo $video, int $i) {
                $pos = max(1, (int) ($video->sort_order ?: ($i + 1)));
                if ($pos > 6) {
                    $pos = $i + 1;
                }

                return [
                    'position' => $pos,
                    'n' => str_pad((string) $pos, 2, '0', STR_PAD_LEFT),
                    'title' => $video->title ?: ($video->expert->company_name ?? 'Video'),
                    'company' => $video->expert->company_name ?? '',
                    'url' => $video->url,
                    'embed' => $video->embedUrl(),
                    'profile_url' => $video->expert?->slug
                        ? route('experts.show', $video->expert->slug)
                        : null,
                ];
            });

        return view('public.home', [
            'heroMatch' => $heroMatch,
            'heroCard' => $heroCard,
            'bannerCards' => $bannerCards,
            'nationalCards' => $nationalCards,
            'nationalContactRemark' => $nationalContactRemark,
            'footerContactEmail' => $this->settings->get(SettingKey::FOOTER_CONTACT_EMAIL, 'kontakt@nachfolge-experten.ch'),
            'navArticleCategories' => $fachGroups,
            'homeVideos' => $homeVideos,
            'marktplatzCards' => $this->expertCardsFromRankings($marktplatzRankings),
            'beraterCards' => $this->expertCardsFromRankings($beraterRankings),
            'juristCards' => $this->expertCardsFromRankings($juristRankings),
            'treuhandCards' => $this->expertCardsFromRankings($treuhandRankings),
            'adInterimCards' => $this->expertCardsFromRankings($adInterimRankings),
            'investorCards' => $this->expertCardsFromRankings($investorRankings),
            'investorAbroadCards' => $this->expertCardsFromRankings($investorAbroadRankings),
            'cantonInvestorCards' => $this->expertCardsFromRankings($cantonInvestorRankings),
            'homeHeader' => HomeHeader::resolve($this->settings),
            'cantonCards' => $this->expertCardsFromRankings($cantonTop),
            'articleTopCards' => $this->articleCardsFromRankings($articleTopRankings),
            'fachGroupTops' => $fachGroupTops,
            'articleCarouselCards' => $articleCarousel->values()->map(function (Article $article, int $i) {
                return [
                    'n' => str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                    'title' => $article->title,
                    'url' => route('blog.show', $article->slug),
                    'excerpt' => Str::limit(strip_tags((string) ($article->excerpt ?: $article->body)), 100),
                ];
            }),
            'upcomingEvents' => $upcomingEvents,
            'cantons' => $cantons,
            'cantonTiles' => $cantonTiles,
            'selectedCanton' => $selectedCanton,
            'selectedCantonStats' => $selectedCantonStats,
            'stats' => $stats,
            'periodLabel' => $periodLabel,
            'groups' => ProfessionalGroup::labels(),
            'searchObjectives' => [
                'verkauf' => 'Unternehmensverkauf',
                'bewertung' => 'Unternehmensbewertung',
                'mbo' => 'MBO / MBI',
                'nachfolge' => 'Nachfolgeplanung',
                'kauf' => 'Kaufberatung',
            ],
        ]);
    }

    /**
     * Group ranking for homepage fachgruppe strips; falls back to approved public experts.
     *
     * @return Collection<int, Ranking>
     */
    private function groupHomeRankings(string $group, ?array $scopes = null): Collection
    {
        $ranked = $this->rankings->nationalTop5($group);
        if ($ranked->isNotEmpty() && $scopes === null) {
            return $ranked;
        }
        if ($ranked->isNotEmpty() && $scopes !== null) {
            $filtered = $ranked->filter(function (Ranking $row) use ($scopes) {
                $scope = (string) ($row->expert->location_scope ?? 'switzerland');

                return in_array($scope, $scopes, true);
            })->values();
            if ($filtered->isNotEmpty()) {
                return $filtered;
            }
        }

        return Expert::query()
            ->where('status', ExpertStatus::APPROVED)
            ->where('is_public', true)
            ->where('professional_group', $group)
            ->when($scopes !== null, fn ($q) => $q->whereIn('location_scope', $scopes))
            ->with('offices.canton')
            ->orderBy('company_name')
            ->limit(6)
            ->get()
            ->values()
            ->map(function (Expert $expert, int $index) {
                $row = new Ranking(['position' => $index + 1]);
                $row->setRelation('expert', $expert);

                return $row;
            });
    }

    /** @return Collection<int, Ranking> */
    private function cantonInvestorRankings(int $cantonId): Collection
    {
        $ranked = $this->rankings->cantonTop5($cantonId, ProfessionalGroup::INVESTOR);
        if ($ranked->isNotEmpty()) {
            return $ranked;
        }

        $chId = \App\Models\Canton::query()->where('code', 'CH')->value('id');

        return Expert::query()
            ->where('status', ExpertStatus::APPROVED)
            ->where('is_public', true)
            ->where('professional_group', ProfessionalGroup::INVESTOR)
            ->where('location_scope', '!=', 'abroad')
            ->whereHas('offices', function ($q) use ($cantonId, $chId) {
                $q->where('canton_id', $cantonId);
                if ($chId) {
                    $q->orWhere('canton_id', $chId);
                }
            })
            ->with('offices.canton')
            ->orderBy('company_name')
            ->limit(6)
            ->get()
            ->values()
            ->map(function (Expert $expert, int $index) {
                $row = new Ranking(['position' => $index + 1]);
                $row->setRelation('expert', $expert);

                return $row;
            });
    }

    /**
     * @param  Collection<int, Ranking>  $rankings
     * @return Collection<int, array<string, mixed>>
     */
    private function expertCardsFromRankings(Collection $rankings): Collection
    {
        $used = [];

        return $rankings
            ->filter(fn (Ranking $row) => $row->expert !== null)
            ->values()
            // Prefer stored ranking position; fall back to list order if missing/duplicate.
            ->map(function (Ranking $row, int $index) use (&$used) {
                $pos = (int) ($row->position ?: ($index + 1));
                if ($pos < 1 || isset($used[$pos])) {
                    $pos = $index + 1;
                    while (isset($used[$pos])) {
                        $pos++;
                    }
                }
                $used[$pos] = true;

                return $this->expertCard($row->expert, $pos, $row->label);
            })
            ->filter()
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function expertCard(?Expert $expert, int $position = 1, ?string $label = null): ?array
    {
        if ($expert === null) {
            return null;
        }

        $office = $expert->primaryOffice();
        $first = trim((string) ($expert->contact_person_name ?: ''));
        $last = trim((string) ($expert->contact_person_last_name ?: ''));
        $personName = trim($first.' '.$last);
        $company = trim((string) $expert->company_name);

        $discreet = $expert->usesDiscreetPublicProfile();
        $displayName = $discreet || $expert->isInvestor()
            ? ($expert->publicDisplayName() ?: ($personName !== '' ? $personName : ($expert->isInvestor() ? 'Investor' : 'Ad Interim')))
            : ($company !== '' ? $company : ($personName !== '' ? $personName : 'Experte'));

        $initialSource = $discreet
            ? ($displayName !== '' ? $displayName : $personName)
            : ($company !== '' ? $company : $personName);
        $initials = mb_strtoupper(mb_substr($initialSource, 0, 2));
        if (mb_strlen($initials) < 2 && $personName !== '') {
            $initials = mb_strtoupper(
                mb_substr($first !== '' ? $first : $personName, 0, 1)
                .mb_substr($last !== '' ? $last : $personName, 0, 1)
            );
        }

        $group = $expert->professional_group ?: ProfessionalGroup::MA_SPECIALIST;

        return [
            'position' => $position,
            'n' => str_pad((string) $position, 2, '0', STR_PAD_LEFT),
            'label' => $label,
            'display_name' => $displayName,
            'company' => $discreet ? '' : $company,
            'person_name' => $discreet
                ? null
                : (($personName !== '' && strcasecmp($personName, $company) !== 0) ? $personName : null),
            'slug' => $expert->slug,
            'url' => route('experts.show', $expert->slug),
            'initials' => $initials,
            'group' => $group,
            'group_label' => ProfessionalGroup::label($group),
            'color' => ProfessionalGroup::color($group),
            'offers_buy' => ($expert->isAdInterim() || $expert->isInvestor()) ? false : (bool) $expert->offers_buy,
            'offers_sell' => ($expert->isAdInterim() || $expert->isInvestor()) ? false : (bool) $expert->offers_sell,
            'rating' => $expert->public_rating !== null ? number_format((float) $expert->public_rating, 1) : null,
            'deals' => $expert->public_deals_count ?: null,
            'city' => $expert->hidesPublicAddress() ? null : ($office ? $office->city : null),
            'canton_code' => ($office && $office->canton) ? $office->canton->code : null,
            'canton_name' => ($office && $office->canton) ? ($office->canton->name_de ?: $office->canton->code) : null,
            'place_line' => $expert->publicPlaceLabel(),
            'logo' => (! $discreet && $expert->logo_path) ? asset('storage/'.$expert->logo_path) : null,
            'investor_region' => $expert->isInvestor() ? $expert->investor_search_region : null,
            'investor_industry' => $expert->isInvestor() ? $expert->investor_search_industry : null,
            'investor_budget' => $expert->isInvestor() ? $expert->investor_budget : null,
        ];
    }

    /**
     * @param  Collection<int, Ranking>  $rankings
     * @return Collection<int, array<string, mixed>>
     */
    private function articleCardsFromRankings(Collection $rankings): Collection
    {
        $used = [];

        return $rankings
            ->filter(fn (Ranking $row) => $row->article !== null)
            ->values()
            ->map(function (Ranking $row, int $index) use (&$used) {
                $article = $row->article;
                $pos = (int) ($row->position ?: ($index + 1));
                if ($pos < 1 || isset($used[$pos])) {
                    $pos = $index + 1;
                    while (isset($used[$pos])) {
                        $pos++;
                    }
                }
                $used[$pos] = true;

                return [
                    'position' => $pos,
                    'n' => str_pad((string) $pos, 2, '0', STR_PAD_LEFT),
                    'title' => $article->title,
                    'url' => route('blog.show', $article->slug),
                    'excerpt' => Str::limit(strip_tags((string) ($article->excerpt ?: $article->body)), 120),
                    'date' => optional($article->published_at)->format('d.m.Y'),
                ];
            });
    }
}
