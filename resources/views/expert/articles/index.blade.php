@extends('layouts.expert')

@section('title', 'Artikel')

@section('breadcrumbs')
    <a href="{{ route('expert.dashboard') }}">Dashboard</a>
    <span>/</span>
    <span>Artikel</span>
@endsection

@section('content')
@php
    $statusLabel = ['published' => 'Veröffentlicht', 'draft' => 'Entwurf', 'blocked' => 'Gesperrt'];
    $pill = ['published' => 'success', 'draft' => 'warning', 'blocked' => 'danger'];
@endphp
<div class="xp-page">
    <header class="xp-hero xp-hero--compact">
        <div class="xp-hero__copy">
            <p class="xp-hero__kicker">Wachstum</p>
            <h1>Artikel</h1>
            <p>Bis 5 Fachbeiträge gratis · ab dem 6. je 5 CHF/Mt. Bestehende Beiträge bleiben aktiv; nur neue Zusatzbeiträge werden verrechnet.</p>
        </div>
        <div class="xp-hero__actions">
            <a class="btn btn--small" href="{{ route('expert.articles.create') }}">Neuer Artikel</a>
            <a class="btn btn--ghost btn--small" href="{{ route('expert.crawl.index') }}">Website-Import</a>
        </div>
    </header>

    <div class="xp-action-strip">
        <div>
            <strong>{{ $articleCount }} Fachbeitrag{{ $articleCount === 1 ? '' : 'e' }}</strong>
            <p>
                @if ($nextArticleCharge)
                    Nächster Beitrag: <strong>{{ $nextArticleCharge['label'] }}</strong>
                    ({{ number_format($nextArticleCharge['price'], 0) }} CHF/Mt.) — Rechnung bei Speichern, Veröffentlichung nach Zahlung.
                @else
                    Noch {{ $freeArticleSlots }} gratis im Kontingent (von 5).
                @endif
            </p>
        </div>
    </div>

    <section class="xp-panel">
        @if ($articles->isEmpty())
            <div class="xp-empty">
                <strong>Noch keine Artikel</strong>
                <p>Erstellen Sie den ersten Beitrag oder importieren Sie Inhalte von Ihrer Website.</p>
                <p style="margin-top:1rem;">
                    <a class="btn btn--small" href="{{ route('expert.articles.create') }}">Artikel schreiben</a>
                </p>
            </div>
        @else
            <div class="table-scroll">
                <table class="entity-table">
                    <thead>
                        <tr>
                            <th>Titel</th>
                            <th>Status</th>
                            <th>Abrechnung</th>
                            <th>Quelle</th>
                            <th>Datum</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($articles as $article)
                            <tr>
                                <td><strong>{{ $article->title }}</strong></td>
                                <td><span class="pill pill--{{ $pill[$article->status] ?? 'muted' }}">{{ $statusLabel[$article->status] ?? $article->status }}</span></td>
                                <td>
                                    @if ($article->is_complimentary)
                                        <span class="pill pill--success">frei</span>
                                    @elseif ($article->invoice_id && $article->status === 'draft')
                                        <span class="pill pill--warning">Zahlung ausstehend</span>
                                    @elseif ($article->invoice_id)
                                        <span class="pill pill--muted">bezahlt</span>
                                    @else
                                        <span class="pill pill--muted">—</span>
                                    @endif
                                </td>
                                <td>{{ $article->is_crawled ? 'Website-Import' : 'Manuell / KI' }}</td>
                                <td>{{ $article->published_at?->format('d.m.Y') ?? $article->created_at->format('d.m.Y') }}</td>
                                <td><a class="btn btn--ghost btn--small" href="{{ route('expert.articles.edit', $article) }}">{{ $article->status === 'draft' ? 'Prüfen' : 'Bearbeiten' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="admin-card__foot">{{ $articles->links() }}</div>
        @endif
    </section>
</div>
@endsection
