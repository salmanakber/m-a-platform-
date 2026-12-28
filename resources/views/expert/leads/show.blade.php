@extends('layouts.expert')

@section('title', 'Anfrage')

@section('breadcrumbs')
    <a href="{{ route('expert.dashboard') }}">Dashboard</a>
    <span>/</span>
    <a href="{{ route('expert.leads.index') }}">Anfragen</a>
    <span>/</span>
    <span>{{ $lead->owner_name }}</span>
@endsection

@section('content')
@php
    $expert = $expert ?? auth()->user()?->resolvePortalExpert();
    $isInterim = $expert?->isAdInterim() ?? false;
    $cvUrl = ($expert && $expert->cv_path) ? asset('storage/'.$expert->cv_path) : null;
    $mailto = 'mailto:'.rawurlencode($lead->email)
        .'?subject='.rawurlencode('Ihre Anfrage auf nachfolge-experten.ch')
        .($cvUrl ? '&body='.rawurlencode("Guten Tag {$lead->owner_name},\n\nvielen Dank für Ihre Anfrage. Anbei / unter dem Link finden Sie eine Kurzfassung meines Profils:\n{$cvUrl}\n\nFreundliche Grüsse") : '');
@endphp

<div class="xp-page">
    <a href="{{ route('expert.leads.index') }}" class="back-link">← Zurück</a>
    <h1 style="font-family:var(--font-display);margin-top:0;">{{ $lead->owner_name }}</h1>

    <dl class="detail-grid">
        <div><dt>E-Mail</dt><dd><a href="mailto:{{ $lead->email }}">{{ $lead->email }}</a></dd></div>
        <div><dt>Telefon</dt><dd>{{ $lead->phone ?? '—' }}</dd></div>
        <div><dt>Kanton</dt><dd>{{ $lead->canton->name_de ?? '—' }}</dd></div>
        <div><dt>Status</dt><dd>{{ $lead->status }}</dd></div>
        <div><dt>Firma</dt><dd>{{ $lead->company_name ?? '—' }}</dd></div>
        <div><dt>Branche</dt><dd>{{ $lead->industry ?? '—' }}</dd></div>
    </dl>

    @if ($lead->message)
        <div class="card"><strong>Nachricht</strong><p style="margin:0.5rem 0 0;">{{ $lead->message }}</p></div>
    @endif

    <div class="xp-action-strip" style="margin:1rem 0;">
        <div>
            <strong>{{ $isInterim ? 'Kurz-CV an Interessenten' : 'CV / Unterlagen an Interessenten' }}</strong>
            <p>
                @if ($cvUrl)
                    Laden Sie Ihr CV als PDF hoch und senden Sie den Link in der Antwort-E-Mail mit.
                @else
                    Noch kein CV hinterlegt. Laden Sie eine PDF unter {{ $isInterim ? 'Profil' : 'Unternehmen' }} hoch — danach können Sie sie mit der Antwort mitsenden.
                @endif
            </p>
        </div>
        <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
            @if ($cvUrl)
                <a class="btn btn--small" href="{{ $cvUrl }}" target="_blank" rel="noopener">CV öffnen</a>
                <a class="btn btn--ghost btn--small" href="{{ $mailto }}">Antwort + CV-Link</a>
            @else
                <a class="btn btn--small" href="{{ route('expert.profile.edit') }}">CV hochladen</a>
                @if ($isInterim)
                    <a class="btn btn--ghost btn--small" href="{{ route('expert.cv.index') }}">CV-Studio</a>
                @endif
            @endif
        </div>
    </div>

    <form method="post" action="{{ route('expert.leads.update-status', $lead) }}" class="card">
        @csrf
        @method('PATCH')
        <div class="form-group">
            <label for="status">Status</label>
            <select class="form-control" name="status" id="status">
                @foreach ($statuses as $s)
                    <option value="{{ $s }}" @selected($lead->status === $s)>{{ $s }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn--small">Aktualisieren</button>
    </form>
</div>
@endsection
