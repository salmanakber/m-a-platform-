<?php

namespace App\Http\Controllers\PublicSite;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\Canton;
use App\Models\Event;
use App\Models\Expert;
use App\Support\ArticleStatus;
use App\Support\EventStatus;
use App\Support\ExpertStatus;
use App\Support\ProfessionalGroup;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function index(): Response
    {
        $urls = [
            ['loc' => route('home'), 'changefreq' => 'daily', 'priority' => '1.0'],
            ['loc' => route('directory.index'), 'changefreq' => 'daily', 'priority' => '0.9'],
            ['loc' => route('cantons.index'), 'changefreq' => 'weekly', 'priority' => '0.8'],
            ['loc' => route('map.index'), 'changefreq' => 'weekly', 'priority' => '0.7'],
            ['loc' => route('blog.index'), 'changefreq' => 'weekly', 'priority' => '0.8'],
            ['loc' => route('events.index'), 'changefreq' => 'weekly', 'priority' => '0.8'],
            ['loc' => route('registration.create'), 'changefreq' => 'monthly', 'priority' => '0.5'],
        ];

        foreach (ProfessionalGroup::labels() as $key => $label) {
            $urls[] = [
                'loc' => route('directory.index', ['gruppe' => $key]),
                'changefreq' => 'weekly',
                'priority' => '0.8',
            ];
        }
        $urls[] = [
            'loc' => route('directory.index', ['gruppe' => ProfessionalGroup::INVESTOR, 'gebiet' => 'ausland']),
            'changefreq' => 'weekly',
            'priority' => '0.7',
        ];

        foreach (Canton::query()->orderBy('code')->get() as $canton) {
            $urls[] = [
                'loc' => route('cantons.show', $canton->code),
                'changefreq' => 'weekly',
                'priority' => '0.7',
            ];
        }

        Expert::query()
            ->where('status', ExpertStatus::APPROVED)
            ->where('is_public', true)
            ->orderBy('id')
            ->get(['slug', 'updated_at'])
            ->each(function (Expert $expert) use (&$urls) {
                $urls[] = [
                    'loc' => route('experts.show', $expert->slug),
                    'lastmod' => optional($expert->updated_at)->toAtomString(),
                    'changefreq' => 'weekly',
                    'priority' => '0.6',
                ];
            });

        Article::query()
            ->where('status', ArticleStatus::PUBLISHED)
            ->orderByDesc('published_at')
            ->get(['slug', 'updated_at'])
            ->each(function (Article $article) use (&$urls) {
                $urls[] = [
                    'loc' => route('blog.show', $article->slug),
                    'lastmod' => optional($article->updated_at)->toAtomString(),
                    'changefreq' => 'monthly',
                    'priority' => '0.6',
                ];
            });

        Event::query()
            ->where('status', EventStatus::PUBLISHED)
            ->orderByDesc('starts_on')
            ->get(['slug', 'updated_at'])
            ->each(function (Event $event) use (&$urls) {
                $urls[] = [
                    'loc' => route('events.show', $event->slug),
                    'lastmod' => optional($event->updated_at)->toAtomString(),
                    'changefreq' => 'weekly',
                    'priority' => '0.5',
                ];
            });

        $xml = view('public.sitemap', ['urls' => $urls])->render();

        return response($xml, 200)->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
