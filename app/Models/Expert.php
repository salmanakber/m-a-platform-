<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Expert extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'company_name',
        'slug',
        'logo_path',
        'contact_photo_path',
        'video_url',
        'experience_areas',
        'diplomas',
        'interim_criteria',
        'equity_capital',
        'cv_path',
        'website',
        'email',
        'billing_email',
        'billing_name',
        'billing_address_line',
        'billing_postal_code',
        'billing_city',
        'phone',
        'description',
        'services_text',
        'offers_buy',
        'offers_sell',
        'professional_group',
        'status',
        'rejection_reason',
        'is_public',
        'contact_person_name',
        'contact_person_last_name',
        'crawl_enabled',
        'crawl_import_articles',
        'crawl_import_events',
        'crawl_use_ai',
        'website_crawl_url',
        'imported_from',
        'import_fingerprint',
        'logo_position',
        'logo_locked',
        'public_rating',
        'public_deals_count',
    ];

    protected $casts = [
        'offers_buy' => 'boolean',
        'offers_sell' => 'boolean',
        'is_public' => 'boolean',
        'crawl_enabled' => 'boolean',
        'crawl_import_articles' => 'boolean',
        'crawl_import_events' => 'boolean',
        'crawl_use_ai' => 'boolean',
        'logo_locked' => 'boolean',
        'public_rating' => 'float',
        'public_deals_count' => 'integer',
        'experience_areas' => 'array',
        'diplomas' => 'array',
        'interim_criteria' => 'array',
    ];

    public function videos(): HasMany
    {
        return $this->hasMany(ExpertVideo::class)->orderBy('sort_order')->orderBy('id');
    }

    public function isAdInterim(): bool
    {
        return ($this->professional_group ?? '') === \App\Support\ProfessionalGroup::AD_INTERIM;
    }

    /** Public list label e.g. «Markus Z». */
    public function publicDisplayName(): string
    {
        if ($this->isAdInterim()) {
            $first = trim((string) ($this->contact_person_name ?: ''));
            $last = trim((string) ($this->contact_person_last_name ?: ''));
            $initial = $last !== '' ? mb_strtoupper(mb_substr($last, 0, 1)) : '';
            if ($first !== '' && $initial !== '') {
                return $first.' '.$initial.'.';
            }
            if ($first !== '') {
                return $first;
            }
        }

        return (string) $this->company_name;
    }

    /** Public canton label for Ad Interim, e.g. «Bern». Never the town. */
    public function publicCantonName(): ?string
    {
        $office = $this->primaryOffice();
        if (! $office) {
            return null;
        }

        $office->loadMissing('canton');
        $name = $office->canton->name_de ?? $office->canton->code ?? null;

        return filled($name) ? (string) $name : null;
    }

    /** Public place shown to visitors. Ad Interim: canton only. */
    public function publicPlaceLabel(): string
    {
        if ($this->isAdInterim()) {
            return $this->publicCantonName() ?: 'Schweiz';
        }

        $office = $this->primaryOffice();
        if (! $office) {
            return 'Schweiz';
        }

        $office->loadMissing('canton');

        return trim(($office->city ?? '').($office->canton ? ' · Kanton '.$office->canton->code : '')) ?: 'Schweiz';
    }

    /** e.g. «Markus Z, Bern, 200kCHF Eigenkapital». */
    public function interimListingLine(): string
    {
        $parts = [$this->publicDisplayName()];
        $cantonName = $this->publicCantonName();
        if ($cantonName) {
            $parts[] = $cantonName;
        }
        if (filled($this->equity_capital)) {
            $parts[] = trim((string) $this->equity_capital).(str_contains(mb_strtolower((string) $this->equity_capital), 'eigenkapital') ? '' : ' Eigenkapital');
        }

        return implode(', ', array_filter($parts));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function offices(): HasMany
    {
        return $this->hasMany(ExpertOffice::class);
    }

    public function primaryOffice(): ?ExpertOffice
    {
        return $this->offices()->where('is_primary', true)->first()
            ?? $this->offices()->orderBy('sort_order')->first();
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function crawlJobs(): HasMany
    {
        return $this->hasMany(CrawlJob::class);
    }

    public function aiSuggestions(): HasMany
    {
        return $this->hasMany(AiSuggestion::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    public function promotionWaitlistEntries(): HasMany
    {
        return $this->hasMany(PromotionWaitlist::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(ExpertMedia::class)->orderBy('sort_order')->orderBy('id');
    }

    public function cvs(): HasMany
    {
        return $this->hasMany(ExpertCv::class)->orderByDesc('updated_at');
    }

    /**
     * Platform operator (KMU Beratungen) — label publicly to avoid "independent" conflict.
     */
    public function isPlatformOperator(): bool
    {
        $name = mb_strtolower(trim((string) $this->company_name));
        $email = mb_strtolower(trim((string) $this->email));
        $website = mb_strtolower(trim((string) $this->website));

        return str_contains($name, 'kmu beratungen')
            || str_contains($email, 'kmuberatungen')
            || str_contains($website, 'kmuberatungen');
    }
}
