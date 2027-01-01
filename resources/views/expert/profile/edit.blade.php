@extends('layouts.expert')

@section('title', 'Profil')

@section('breadcrumbs')
    <a href="{{ route('expert.dashboard') }}">Dashboard</a>
    <span>/</span>
    <span>{{ ($expert?->isAdInterim() ?? false) ? 'Mein Profil' : 'Unternehmen' }}</span>
@endsection

@section('content')
@php
    $isInterim = $expert?->isAdInterim() ?? false;
    $statusLabel = [
        'pending' => 'Ausstehend',
        'approved' => 'Freigegeben',
        'rejected' => 'Abgelehnt',
        'disabled' => 'Deaktiviert',
    ];
    $statusPill = [
        'pending' => 'warning',
        'approved' => 'success',
        'rejected' => 'danger',
        'disabled' => 'muted',
    ];
@endphp

<div class="xp-page">
    <header class="xp-hero xp-hero--compact">
        <div class="xp-hero__copy">
            <p class="xp-hero__kicker">{{ $isInterim ? 'Ad Interim' : 'Unternehmen' }}</p>
            <h1>Profil bearbeiten</h1>
            @if ($isInterim)
                <p>Öffentlich sichtbar: Vorname + Initial (z.&nbsp;B. Oliver A.), Ort und ein Kurzprofil. Den ausführlichen Lebenslauf stellen Sie bei Anfragen bereit.</p>
            @else
                <p>Öffentlich sichtbar sind Name, Adresse, Ort und Logo. Weitere Felder steuern Ihr Dashboard und Anfragen.</p>
            @endif
        </div>
        @if ($isInterim)
            <div class="xp-hero__actions">
                <a class="btn btn--small" href="{{ route('expert.cv.index') }}">CV-Studio →</a>
            </div>
        @endif
    </header>

    @if (!$expert)
        <div class="xp-empty">Kein Profil vorhanden.</div>
    @else
        @if ($isInterim)
            <div class="xp-action-strip" style="margin-bottom:1rem;">
                <div>
                    <strong>Kurz-CV für Anfragen</strong>
                    <p>Auf dem öffentlichen Profil erscheint nur das Kurzprofil. Laden Sie hier eine kompakte PDF-Fassung hoch — bei einer Anfrage können Sie sie in der Antwort mitsenden.</p>
                </div>
                <a class="btn btn--small" href="{{ route('expert.cv.index') }}">CV-Studio öffnen</a>
            </div>
        @endif
        <div class="xp-profile-layout">
            <form method="post" action="{{ route('expert.profile.update') }}" enctype="multipart/form-data" class="xp-panel">
                @csrf
                @method('PUT')

                <div class="xp-panel__head">
                    <div>
                        <h2>Stammdaten</h2>
                        <p>{{ $isInterim ? 'Person und Erreichbarkeit.' : 'Firma und Erreichbarkeit.' }}</p>
                    </div>
                </div>

                @unless ($isInterim)
                <div class="form-group">
                    <label for="company_name">Firma *</label>
                    <input class="form-control" type="text" name="company_name" id="company_name" value="{{ old('company_name', $expert->company_name) }}" required>
                </div>
                @else
                <input type="hidden" name="company_name" value="{{ old('company_name', $expert->company_name) }}">
                @endunless
                <div class="form-row">
                    <div class="form-group">
                        <label for="email">E-Mail *</label>
                        <input class="form-control" type="email" name="email" id="email" value="{{ old('email', $expert->email) }}" required>
                    </div>
                    <div class="form-group">
                        <label for="phone">Telefon</label>
                        <input class="form-control" type="text" name="phone" id="phone" value="{{ old('phone', $expert->phone) }}">
                    </div>
                </div>
                <div class="form-group">
                    <label for="website">Website</label>
                    <input class="form-control" type="text" name="website" id="website" value="{{ old('website', $expert->website) }}" placeholder="www.beispiel.ch oder https://…">
                    <p class="field-hint">Domain reicht — https:// wird automatisch ergänzt.</p>
                </div>

                <div class="xp-panel__head" style="margin-top:0.5rem;">
                    <div>
                        <h2>Rechnungsadresse (Buchhaltung)</h2>
                        <p>Optional abweichend vom Profil — z.&nbsp;B. Buchhaltungsabteilung. Wird für Rechnungsversand genutzt.</p>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="billing_email">Rechnungs-E-Mail</label>
                        <input class="form-control" type="email" name="billing_email" id="billing_email" value="{{ old('billing_email', $expert->billing_email) }}" placeholder="{{ $expert->email }}">
                    </div>
                    <div class="form-group">
                        <label for="billing_name">Rechnungsempfänger</label>
                        <input class="form-control" type="text" name="billing_name" id="billing_name" value="{{ old('billing_name', $expert->billing_name) }}" placeholder="{{ $expert->company_name }}">
                    </div>
                </div>
                <div class="form-group">
                    <label for="billing_address_line">Rechnungsadresse</label>
                    <input class="form-control" type="text" name="billing_address_line" id="billing_address_line" value="{{ old('billing_address_line', $expert->billing_address_line) }}">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="billing_postal_code">PLZ</label>
                        <input class="form-control" type="text" name="billing_postal_code" id="billing_postal_code" value="{{ old('billing_postal_code', $expert->billing_postal_code) }}">
                    </div>
                    <div class="form-group">
                        <label for="billing_city">Ort</label>
                        <input class="form-control" type="text" name="billing_city" id="billing_city" value="{{ old('billing_city', $expert->billing_city) }}">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="contact_person_name">{{ $isInterim ? 'Vorname *' : 'Ansprechpartner Vorname' }}</label>
                        <input class="form-control" type="text" name="contact_person_name" id="contact_person_name" value="{{ old('contact_person_name', $expert->contact_person_name) }}" @if($isInterim) required @endif>
                    </div>
                    <div class="form-group">
                        <label for="contact_person_last_name">{{ $isInterim ? 'Nachname *' : 'Nachname' }}</label>
                        <input class="form-control" type="text" name="contact_person_last_name" id="contact_person_last_name" value="{{ old('contact_person_last_name', $expert->contact_person_last_name) }}" @if($isInterim) required @endif>
                        @if ($isInterim)
                            <p class="field-hint">Öffentlich erscheint nur Vorname + Initial, z.&nbsp;B. «Oliver A.».</p>
                        @endif
                    </div>
                </div>

                <div class="xp-panel__head" style="margin-top:0.5rem;">
                    <div>
                        <h2>Darstellung &amp; Leistungen</h2>
                        <p>Texte und Fokus für Ihr öffentliches Profil.</p>
                    </div>
                </div>

                <div class="form-group">
                    <label for="description">Beschreibung</label>
                    <textarea class="form-control" name="description" id="description" rows="5">{{ old('description', $expert->description) }}</textarea>
                </div>
                <div class="form-group">
                    <label for="services_text">Leistungen / Spezialisierungen</label>
                    <textarea class="form-control" name="services_text" id="services_text" rows="3">{{ old('services_text', $expert->services_text) }}</textarea>
                </div>

                @unless ($isInterim)
                <fieldset class="register-focus" style="margin-bottom:1.15rem;">
                    <legend>Beratungsschwerpunkt</legend>
                    <div class="register-focus__grid">
                        <label class="register-focus__card">
                            <input type="checkbox" name="offers_buy" value="1" @checked(old('offers_buy', $expert->offers_buy))>
                            <span class="register-focus__card-body">
                                <span class="register-focus__tag">Buy</span>
                                <strong>Kaufberatung</strong>
                                <span>Unterstützung für Käufer</span>
                            </span>
                        </label>
                        <label class="register-focus__card">
                            <input type="checkbox" name="offers_sell" value="1" @checked(old('offers_sell', $expert->offers_sell))>
                            <span class="register-focus__card-body">
                                <span class="register-focus__tag">Sell</span>
                                <strong>Verkaufsberatung</strong>
                                <span>Begleitung von Veräusserungen</span>
                            </span>
                        </label>
                    </div>
                </fieldset>
                @endunless

                <div class="form-row">
                    <div class="form-group">
                        <label for="professional_group">Fachgruppe</label>
                        <select class="form-control" name="professional_group" id="professional_group">
                            @foreach (($professionalGroups ?? []) as $groupKey => $groupLabel)
                                <option value="{{ $groupKey }}" @selected(old('professional_group', $expert->professional_group ?? 'ma_specialist') === $groupKey)>{{ $groupLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    @unless ($isInterim)
                    <div class="form-group">
                        <label for="logo_position">Logo-Position auf Karten</label>
                        <select class="form-control" name="logo_position" id="logo_position">
                            @php $logoPos = old('logo_position', $expert->logo_position ?? 'left'); @endphp
                            <option value="left" @selected($logoPos === 'left')>Links</option>
                            <option value="center" @selected($logoPos === 'center')>Mitte</option>
                            <option value="right" @selected($logoPos === 'right')>Rechts</option>
                        </select>
                        <p class="field-hint" style="margin-top:0.35rem;">Steuert die Ausrichtung des Logos in Verzeichnis- und Profilkarten.</p>
                    </div>
                    @endunless
                </div>

                @unless ($isInterim)
                <div class="form-group">
                    <label for="logo">Logo aktualisieren</label>
                    <label class="register-upload" for="logo">
                        <input type="file" name="logo" id="logo" accept="image/png,image/jpeg,image/webp,image/gif" class="register-upload__input">
                        <span class="register-upload__icon" aria-hidden="true"></span>
                        <span class="register-upload__title">Logo hochladen</span>
                        <span class="register-upload__meta" id="logoFileName">PNG, JPG oder WebP · max. 4 MB</span>
                    </label>
                    @error('logo')<p class="field-error">{{ $message }}</p>@enderror
                    @if ($expert->logo_locked)
                        <p class="field-hint">Manuelles Logo ist geschützt und wird bei Website-Importen nicht überschrieben.</p>
                    @endif
                </div>
                @endunless

                <div class="xp-panel__head" style="margin-top:0.5rem;">
                    <div>
                        <h2>Investoren</h2>
                        <p>Öffentlich: Suchgebiet Region, Branche und Budget. Name ein/aus — aus entspricht Ad Interim.</p>
                    </div>
                </div>
                <div class="form-group">
                    <label><input type="checkbox" name="public_name_visible" value="1" @checked(old('public_name_visible', $expert->public_name_visible))> Name öffentlich anzeigen</label>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="investor_search_region">Suchgebiet: Region</label>
                        <textarea class="form-control" name="investor_search_region" id="investor_search_region" rows="2">{{ old('investor_search_region', $expert->investor_search_region) }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="investor_search_industry">Suchgebiet: Branche</label>
                        <textarea class="form-control" name="investor_search_industry" id="investor_search_industry" rows="2">{{ old('investor_search_industry', $expert->investor_search_industry) }}</textarea>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="investor_budget">Grösse / Budget</label>
                        <textarea class="form-control" name="investor_budget" id="investor_budget" rows="2">{{ old('investor_budget', $expert->investor_budget) }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="location_scope">Suchgebiet-Raum</label>
                        <select class="form-control" name="location_scope" id="location_scope">
                            @php $scope = old('location_scope', $expert->location_scope ?? 'switzerland'); @endphp
                            <option value="switzerland" @selected($scope === 'switzerland')>Ganze Schweiz</option>
                            <option value="canton" @selected($scope === 'canton')>Kanton / Region</option>
                            <option value="abroad" @selected($scope === 'abroad')>Ausland</option>
                            <option value="both" @selected($scope === 'both')>Schweiz und Ausland</option>
                        </select>
                    </div>
                </div>

                <div class="xp-panel__head" style="margin-top:0.5rem;">
                    <div>
                        <h2>Ad Interim / Future Owner</h2>
                        <p>Bei Fachgruppe «Ad Interim Nachfolge» öffentlich als z.&nbsp;B. «Oliver A., Bern, 200kCHF Eigenkapital».</p>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="equity_capital">Eigenkapital (Ihre Investitionsmöglichkeit)</label>
                        <input class="form-control" type="text" name="equity_capital" id="equity_capital" value="{{ old('equity_capital', $expert->equity_capital) }}" placeholder="z. B. 200kCHF">
                    </div>
                    <div class="form-group">
                        <label for="experience_areas">Erfahrungsbereiche (eine Zeile pro Eintrag)</label>
                        <textarea class="form-control" name="experience_areas" id="experience_areas" rows="3">{{ old('experience_areas', \App\Support\TextLines::toTextarea($expert->experience_areas)) }}</textarea>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="diplomas">Diplome / Ausbildungen</label>
                        <textarea class="form-control" name="diplomas" id="diplomas" rows="3">{{ old('diplomas', \App\Support\TextLines::toTextarea($expert->diplomas)) }}</textarea>
                    </div>
                    <div class="form-group">
                        <label for="interim_criteria">Kriterien / Präferenzen</label>
                        <textarea class="form-control" name="interim_criteria" id="interim_criteria" rows="3">{{ old('interim_criteria', \App\Support\TextLines::toTextarea($expert->interim_criteria)) }}</textarea>
                    </div>
                </div>

                <div class="xp-panel__head" style="margin-top:0.5rem;">
                    <div>
                        <h2>Berater-Foto &amp; Video</h2>
                        <p>Wird auf Ihrem öffentlichen Profil angezeigt.</p>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="contact_photo">Foto der Kontaktperson / Berater</label>
                        <input class="form-control" type="file" name="contact_photo" id="contact_photo" accept="image/png,image/jpeg,image/webp,image/gif">
                        @error('contact_photo')<p class="field-error">{{ $message }}</p>@enderror
                        @if ($expert->contact_photo_path)
                            <p style="margin:0.5rem 0 0;"><img src="{{ asset('storage/'.$expert->contact_photo_path) }}" alt="" style="max-height:96px;border-radius:8px;"></p>
                            <label style="display:inline-flex;gap:0.35rem;align-items:center;margin-top:0.35rem;">
                                <input type="checkbox" name="remove_contact_photo" value="1"> Foto entfernen
                            </label>
                        @endif
                    </div>
                    <div class="form-group">
                        <label for="video_url">Haupt-Video (Profil)</label>
                        <input class="form-control" type="text" name="video_url" id="video_url" value="{{ old('video_url', $expert->video_url) }}" placeholder="youtube.com/… oder https://…">
                        @error('video_url')<p class="field-error">{{ $message }}</p>@enderror
                        <p class="field-hint">Ein Link reicht. Weitere Videos: <a href="{{ route('expert.videos.index') }}">Videos verwalten</a> (1 frei, weitere kostenpflichtig).</p>
                    </div>
                </div>

                <div class="form-group">
                    <label for="gallery">Weitere Bilder für Ihr Listing <em style="font-style:normal;color:var(--stone);font-weight:400;">(optional)</em></label>
                    <p class="field-hint" style="margin-top:0;">Bis zu 6 Bilder für Ihr öffentliches Profil — Team, Büro oder Projekte.</p>

                    @if (($media ?? collect())->isNotEmpty())
                        <div class="xp-media-grid">
                            @foreach ($media as $item)
                                <label class="xp-media-tile">
                                    <img src="{{ asset('storage/'.$item->path) }}" alt="">
                                    <span>
                                        <input type="checkbox" name="remove_media[]" value="{{ $item->id }}">
                                        Entfernen
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    @endif

                    @if (($media ?? collect())->count() < 6)
                        <label class="register-upload" for="gallery" style="margin-top:0.75rem;">
                            <input class="register-upload__input" type="file" name="gallery[]" id="gallery" accept="image/png,image/jpeg,image/webp,image/gif" multiple>
                            <span class="register-upload__icon" aria-hidden="true"></span>
                            <span class="register-upload__title">Bilder hinzufügen</span>
                            <span class="register-upload__meta" id="galleryFileName">Mehrfachauswahl möglich · je max. 4 MB</span>
                        </label>
                    @endif
                    @error('gallery')<p class="field-error">{{ $message }}</p>@enderror
                    @error('gallery.*')<p class="field-error">{{ $message }}</p>@enderror
                </div>

                <div class="xp-crawl-hint">
                    <div>
                        <strong>{{ $isInterim ? 'Wohnort &amp; Karte' : 'Adresse &amp; Karte' }}</strong>
                        <p>
                            @if ($isInterim)
                                Strasse, PLZ und Ort legen Sie unter Wohnort / Adresse fest — dort werden auch die Karten-Koordinaten gesetzt.
                            @else
                                Strasse, PLZ und Ort legen Sie unter Standorte fest — dort werden auch die Karten-Koordinaten gesetzt.
                            @endif
                        </p>
                    </div>
                    <a class="btn btn--ghost btn--small" href="{{ route('expert.offices.index') }}">Zur Adresse</a>
                </div>

                <div class="form-group">
                    <label for="cv_file">CV (PDF) für Anfragen</label>
                    <input class="form-control" type="file" name="cv_file" id="cv_file" accept="application/pdf,.pdf">
                    @error('cv_file')<p class="field-error">{{ $message }}</p>@enderror
                    @if ($expert->cv_path)
                        <p class="field-hint" style="margin-top:0.35rem;">
                            Aktuell hinterlegt:
                            <a href="{{ asset('storage/'.$expert->cv_path) }}" target="_blank" rel="noopener">CV öffnen</a>
                        </p>
                    @else
                        <p class="field-hint" style="margin-top:0.35rem;">Optional — nicht öffentlich. Bei einer Anfrage können Sie den CV-Link in der Antwort-E-Mail mitsenden.</p>
                    @endif
                </div>
                @if ($isInterim)
                <div class="xp-crawl-hint">
                    <div>
                        <strong>CV-Studio</strong>
                        <p>Ausführlichen Lebenslauf pflegen oder per KI eine kompakte Fassung erzeugen — für Antworten an interessierte Parteien.</p>
                    </div>
                    <a class="btn btn--ghost btn--small" href="{{ route('expert.cv.index') }}">Zum CV-Studio</a>
                </div>
                @else
                <div class="xp-crawl-hint">
                    <div>
                        <strong>Website-Import</strong>
                        <p>Beiträge von Ihrer Website übernehmen Sie im eigenen Import-Bereich.</p>
                    </div>
                    <a class="btn btn--ghost btn--small" href="{{ route('expert.crawl.index') }}">Zum Import</a>
                </div>
                @endif

                <button type="submit" class="btn">Änderungen speichern</button>
            </form>

            <aside class="xp-side">
                <section class="xp-panel">
                    <div class="xp-panel__head"><div><h2>Status</h2></div></div>
                    <p><span class="pill pill--{{ $statusPill[$expert->status] ?? 'muted' }}">{{ $statusLabel[$expert->status] ?? $expert->status }}</span></p>
                    @if ($isInterim)
                        <p class="xp-muted">Öffentlich: {{ $expert->publicDisplayName() ?: 'Vorname + Initial' }}, {{ $expert->publicPlaceLabel() }}</p>
                        <a class="btn btn--ghost btn--small" href="{{ route('expert.cv.index') }}" style="margin-bottom:0.65rem;">Lebenslauf öffnen</a>
                    @elseif ($expert->logo_path)
                        <img class="xp-logo-preview" src="{{ asset('storage/'.$expert->logo_path) }}?v={{ optional($expert->updated_at)->timestamp }}" alt="Logo">
                    @else
                        <p class="xp-muted">Noch kein Logo hinterlegt.</p>
                    @endif
                    <p class="xp-muted">Öffentliche Vorschau nur bei freigegebenen, öffentlichen Profilen.</p>
                    @if ($expert->is_public && $expert->status === 'approved')
                        <a class="btn btn--ghost btn--small" href="{{ route('experts.show', $expert->slug) }}" target="_blank" rel="noopener">Öffentliches Profil</a>
                    @endif
                </section>
            </aside>
        </div>
    @endif
</div>

<script>
(function () {
    var logo = document.getElementById('logo');
    var nameEl = document.getElementById('logoFileName');
    if (logo && nameEl) {
        logo.addEventListener('change', function () {
            var file = logo.files && logo.files[0];
            nameEl.textContent = file ? file.name : 'PNG, JPG oder WebP · max. 4 MB';
            logo.closest('.register-upload').classList.toggle('has-file', !!file);
        });
    }

    var gallery = document.getElementById('gallery');
    var galleryName = document.getElementById('galleryFileName');
    if (gallery && galleryName) {
        gallery.addEventListener('change', function () {
            var count = gallery.files ? gallery.files.length : 0;
            galleryName.textContent = count
                ? count + ' Datei(en) ausgewählt'
                : 'Mehrfachauswahl möglich · je max. 4 MB';
            gallery.closest('.register-upload').classList.toggle('has-file', count > 0);
        });
    }
})();
</script>
@endsection
