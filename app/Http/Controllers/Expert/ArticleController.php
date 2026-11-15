<?php

namespace App\Http\Controllers\Expert;

use App\Http\Controllers\Controller;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\InvoiceProduct;
use App\Services\Article\ArticleAiService;
use App\Services\Email\NotificationService;
use App\Services\Invoice\InvoiceService;
use App\Support\AddOnQuota;
use App\Support\ArticleStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ArticleController extends Controller
{
    public function __construct(
        private ArticleAiService $articleAi,
        private InvoiceService $invoices,
        private NotificationService $notifications
    ) {
    }

    public function index(): View
    {
        $expert = Auth::user()?->resolvePortalExpert();

        $articles = $expert
            ? Article::query()->where('expert_id', $expert->id)->with(['category', 'invoice'])->orderByDesc('created_at')->paginate(15)
            : Article::query()->whereRaw('1 = 0')->paginate(15);

        $count = $expert ? (int) Article::query()->where('expert_id', $expert->id)->count() : 0;

        return view('expert.articles.index', [
            'articles' => $articles,
            'articleCount' => $count,
            'nextArticleCharge' => AddOnQuota::articleChargeForCount($count + 1),
            'freeArticleSlots' => max(0, AddOnQuota::ARTICLE_FREE - $count),
        ]);
    }

    public function create(): View
    {
        return view('expert.articles.create', [
            'categories' => ArticleCategory::query()->orderBy('sort_order')->orderBy('name_de')->get(),
        ]);
    }

    public function generateAi(Request $request): JsonResponse
    {
        $expert = $this->requireExpert();

        $validated = $request->validate([
            'topic' => ['required', 'string', 'min:8', 'max:1000'],
            'tone' => ['nullable', 'string', 'max:120'],
            'category_id' => ['nullable', 'exists:article_categories,id'],
            'phase' => ['nullable', 'in:outline,body,full'],
            'title' => ['nullable', 'string', 'max:240'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'headings' => ['nullable', 'array', 'max:8'],
            'headings.*' => ['string', 'max:160'],
        ]);

        $phase = $validated['phase'] ?? 'full';
        $tone = $validated['tone'] ?? null;
        $categoryId = isset($validated['category_id']) ? (int) $validated['category_id'] : null;

        try {
            if ($phase === 'outline') {
                return response()->json($this->articleAi->generateOutline(
                    $expert,
                    $validated['topic'],
                    $tone,
                    $categoryId
                ));
            }

            if ($phase === 'body') {
                $title = trim((string) ($validated['title'] ?? ''));
                $headings = array_values(array_filter($validated['headings'] ?? []));
                if ($title === '' || $headings === []) {
                    return response()->json(['message' => 'Titel und Gliederung fehlen für den Text.'], 422);
                }

                return response()->json($this->articleAi->generateBody(
                    $expert,
                    $validated['topic'],
                    $title,
                    $headings,
                    $tone,
                    $validated['excerpt'] ?? null
                ));
            }

            $article = $this->articleAi->generate(
                $expert,
                $validated['topic'],
                $tone,
                $categoryId
            );
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Artikel konnte nicht generiert werden.',
            ], 422);
        }

        return response()->json($article);
    }

    public function store(Request $request): RedirectResponse
    {
        $expert = $this->requireExpert();

        $validated = $this->validateArticle($request);

        $categoryId = $validated['category_id']
            ?? ArticleCategory::query()->orderBy('sort_order')->value('id');

        if ($categoryId === null) {
            return back()->withInput()->with('error', 'Keine Artikelkategorie vorhanden. Bitte Admin kontaktieren.');
        }

        $slug = $this->uniqueSlug($validated['title']);

        $existing = (int) Article::query()->where('expert_id', $expert->id)->count();
        $nextCount = $existing + 1;
        $charge = AddOnQuota::articleChargeForCount($nextCount);

        $invoice = null;
        $isComplimentary = $charge === null;
        $status = ArticleStatus::PUBLISHED;
        $publishedAt = now();

        if ($charge !== null) {
            $product = InvoiceProduct::query()->where('sku', $charge['sku'])->where('is_active', true)->first();
            if ($product === null) {
                return back()->withInput()->with('error', 'Preisprodukt für zusätzliche Fachbeiträge fehlt. Bitte Admin kontaktieren.');
            }
            $invoice = $this->invoices->createFromProduct($expert, $product, [
                'service_title' => $product->name,
                'service_detail' => $charge['label'].' · '.$validated['title'],
            ]);
            $this->invoices->notifyCreated($invoice);
            // Bis zur Zahlung als Entwurf — nicht öffentlich.
            $status = ArticleStatus::DRAFT;
            $publishedAt = null;
        }

        $data = [
            'expert_id' => $expert->id,
            'category_id' => $categoryId,
            'title' => $validated['title'],
            'slug' => $slug,
            'excerpt' => $validated['excerpt'] ?? null,
            'body' => $validated['body'] ?? null,
            'status' => $status,
            'published_at' => $publishedAt,
            'is_crawled' => false,
            'is_complimentary' => $isComplimentary,
            'invoice_id' => $invoice?->id,
        ];

        if ($request->hasFile('cover_image') && $request->file('cover_image')->isValid()) {
            $data['cover_image'] = $request->file('cover_image')->store('articles/covers', 'public');
        }

        $article = Article::query()->create($data);
        $this->syncGallery($request, $article);

        $this->notifications->notifyAdminPlatformChange(
            'Neuer Fachbeitrag',
            $expert->company_name.' hat «'.$article->title.'» erfasst.',
            route('admin.experts.show', $expert)
        );

        if ($invoice) {
            return redirect()
                ->route('expert.articles.edit', $article)
                ->with(
                    'success',
                    $charge['label'].' erfasst (CHF '.number_format($charge['price'], 0).'/Mt.). Rechnung '
                    .$invoice->invoice_number.' — nach Zahlung wird der Beitrag veröffentlicht.'
                );
        }

        return redirect()
            ->route('expert.articles.edit', $article)
            ->with('success', 'Artikel veröffentlicht.');
    }

    public function edit(Article $article): View
    {
        $this->authorizeArticle($article);

        return view('expert.articles.edit', [
            'article' => $article->load('images'),
            'categories' => ArticleCategory::query()->orderBy('sort_order')->orderBy('name_de')->get(),
        ]);
    }

    public function update(Request $request, Article $article): RedirectResponse
    {
        $this->authorizeArticle($article);

        $validated = $this->validateArticle($request);

        $action = $request->input('action', 'save');

        $data = [
            'category_id' => $validated['category_id'] ?? null,
            'title' => $validated['title'],
            'excerpt' => $validated['excerpt'] ?? null,
            'body' => $validated['body'] ?? null,
        ];

        if ($action === 'publish') {
            $data['status'] = ArticleStatus::PUBLISHED;
            $data['published_at'] = $article->published_at ?: now();
        } elseif ($action === 'draft') {
            $data['status'] = ArticleStatus::DRAFT;
            $data['published_at'] = null;
        }

        if ($request->hasFile('cover_image')) {
            if ($article->cover_image) {
                Storage::disk('public')->delete($article->cover_image);
            }
            $data['cover_image'] = $request->file('cover_image')->store('articles/covers', 'public');
        }

        $expert = $this->requireExpert();

        // Bezahlte, noch offene Beiträge nicht vor Zahlung veröffentlichen.
        if ($action === 'publish' && $article->invoice_id) {
            $paid = $article->invoice && $article->invoice->payment_status === \App\Support\InvoicePaymentStatus::PAID;
            if (! $paid) {
                return back()->with('error', 'Dieser Fachbeitrag wird nach Zahlung der Rechnung veröffentlicht.');
            }
        }

        // Importierte/ältere Entwürfe ab dem 6. Beitrag: Rechnung erzeugen und erst nach Zahlung freigeben.
        if (
            $action === 'publish'
            && $article->status !== ArticleStatus::PUBLISHED
            && ! $article->invoice_id
            && ! $article->is_complimentary
        ) {
            $rank = (int) Article::query()
                ->where('expert_id', $expert->id)
                ->where('id', '<=', $article->id)
                ->count();
            $charge = AddOnQuota::articleChargeForCount(max($rank, AddOnQuota::ARTICLE_FREE + 1));
            if ($charge !== null) {
                $product = InvoiceProduct::query()->where('sku', $charge['sku'])->where('is_active', true)->first();
                if ($product === null) {
                    return back()->with('error', 'Preisprodukt für zusätzliche Fachbeiträge fehlt. Bitte Admin kontaktieren.');
                }
                $invoice = $this->invoices->createFromProduct($expert, $product, [
                    'service_title' => $product->name,
                    'service_detail' => $charge['label'].' · '.$article->title,
                ]);
                $this->invoices->notifyCreated($invoice);
                $article->update(array_merge($data, [
                    'status' => ArticleStatus::DRAFT,
                    'published_at' => null,
                    'invoice_id' => $invoice->id,
                    'is_complimentary' => false,
                ]));
                $this->syncGallery($request, $article);

                return back()->with(
                    'success',
                    $charge['label'].' — Rechnung '.$invoice->invoice_number
                    .' (CHF '.number_format($charge['price'], 0).'/Mt.). Veröffentlichung nach Zahlung.'
                );
            }
        }

        $article->update($data);
        $this->syncGallery($request, $article);

        $this->notifications->notifyAdminPlatformChange(
            'Fachbeitrag aktualisiert',
            $expert->company_name.' hat «'.$article->title.'» aktualisiert.',
            route('admin.experts.show', $expert)
        );

        return back()->with(
            'success',
            $action === 'publish' ? 'Artikel geprüft und veröffentlicht.' : 'Artikel gespeichert.'
        );
    }

    public function destroy(Article $article): RedirectResponse
    {
        $this->authorizeArticle($article);
        $expert = $this->requireExpert();
        $title = $article->title;

        if ($article->cover_image) {
            Storage::disk('public')->delete($article->cover_image);
        }

        $article->delete();

        $this->notifications->notifyAdminPlatformChange(
            'Fachbeitrag entfernt',
            $expert->company_name.' hat «'.$title.'» entfernt.',
            route('admin.experts.show', $expert)
        );

        return redirect()
            ->route('expert.articles.index')
            ->with('success', 'Artikel gelöscht.');
    }

    private function requireExpert()
    {
        $expert = Auth::user()?->resolvePortalExpert();

        if ($expert === null) {
            abort(403);
        }

        return $expert;
    }

    private function authorizeArticle(Article $article): void
    {
        $expert = Auth::user()?->resolvePortalExpert();

        if ($expert === null || (int) $article->expert_id !== (int) $expert->id) {
            abort(403);
        }

        $article->loadMissing('invoice');
    }

    /** @return array<string, mixed> */
    private function validateArticle(Request $request): array
    {
        return $request->validate([
            'category_id' => ['nullable', 'exists:article_categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string'],
            'cover_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'gallery_images' => ['nullable', 'array', 'max:8'],
            'gallery_images.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'remove_images' => ['nullable', 'array'],
            'remove_images.*' => ['integer'],
        ]);
    }

    private function syncGallery(Request $request, Article $article): void
    {
        $removeIds = collect($request->input('remove_images', []))->map(fn ($id) => (int) $id)->filter();

        if ($removeIds->isNotEmpty()) {
            $images = $article->images()->whereIn('id', $removeIds)->get();
            foreach ($images as $image) {
                Storage::disk('public')->delete($image->path);
                $image->delete();
            }
        }

        if (! $request->hasFile('gallery_images')) {
            return;
        }

        $sort = (int) $article->images()->max('sort_order');
        Storage::disk('public')->makeDirectory('articles/gallery');

        foreach ($request->file('gallery_images') as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $sort++;
            $article->images()->create([
                'path' => $file->store('articles/gallery', 'public'),
                'sort_order' => $sort,
            ]);
        }
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base !== '' ? $base : Str::random(8);
        $original = $slug;
        $counter = 1;

        while (Article::query()->where('slug', $slug)->exists()) {
            $slug = $original.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
