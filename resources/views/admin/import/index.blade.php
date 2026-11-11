@extends('layouts.admin')

@section('title', 'Import')

@section('breadcrumbs')
    <a href="{{ route('admin.dashboard') }}">Admin</a>
    <span>/</span>
    <span>Import</span>
@endsection

@section('content')
@php
    $statusMap = [
        'completed' => ['label' => 'Abgeschlossen', 'pill' => 'success'],
        'failed' => ['label' => 'Fehlgeschlagen', 'pill' => 'danger'],
        'running' => ['label' => 'Läuft', 'pill' => 'warning'],
    ];
@endphp

<div class="admin-page" data-import-page
     data-import-url="{{ route('admin.import.store') }}"
     data-run-url-template="{{ url('/admin/import') }}/__ID__">
    <header class="admin-page-hero">
        <div>
            <p class="page-kicker">Daten</p>
            <h1>Experten-Import</h1>
            <p>Listen hochladen — Einträge landen als ausstehend und bleiben unsichtbar, bis Sie sie freigeben.</p>
        </div>
        <div class="admin-page-hero__actions">
            <a class="btn btn--ghost btn--small" href="{{ route('admin.import.template') }}">CSV-Vorlage</a>
            <a class="btn btn--small" href="{{ route('admin.experts.index', ['status' => 'pending']) }}">
                Pending prüfen{{ ($pendingImported ?? 0) > 0 ? ' ('.$pendingImported.')' : '' }}
            </a>
        </div>
    </header>

    @include('partials.flash')

    <div class="import-flash" data-import-flash hidden></div>

    <div class="import-layout">
        <section class="admin-card">
            <div class="admin-card__head">
                <h2>1 · Datei wählen</h2>
                <p>XLSX, XLS oder CSV — Spalten werden automatisch erkannt. Import läuft per AJAX.</p>
            </div>

            <form method="post" action="{{ route('admin.import.store') }}" enctype="multipart/form-data" class="import-form" data-import-form>
                @csrf
                <input type="hidden" name="ajax" value="1">

                <div class="import-drop" data-import-drop tabindex="0" role="button" aria-label="Datei hier ablegen oder auswählen">
                    <input class="import-drop__input" type="file" name="file" id="file" accept=".xlsx,.xls,.csv,text/csv" data-import-file>
                    <div class="import-drop__idle" data-import-idle>
                        <span class="import-drop__icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="28" height="28"><path fill="currentColor" d="M12 3l4.2 4.2-1.4 1.4L13 6.8V15h-2V6.8L9.2 8.6 7.8 7.2 12 3zm-7 14h14v2H5v-2z"/></svg>
                        </span>
                        <strong>Datei auswählen oder hier ablegen</strong>
                        <span>.xlsx · .xls · .csv — max. 50 MB</span>
                    </div>
                    <div class="import-drop__file" data-import-selected hidden>
                        <span class="import-drop__file-icon" aria-hidden="true">📄</span>
                        <div class="import-drop__file-meta">
                            <strong data-import-filename>—</strong>
                            <span data-import-filesize></span>
                        </div>
                        <button type="button" class="import-drop__clear" data-import-clear aria-label="Datei entfernen">✕</button>
                    </div>
                </div>
                <div class="field-error" data-import-file-error hidden></div>

                <label class="import-option {{ $defaultExists ? 'is-ready' : 'is-missing' }}">
                    <input type="checkbox" name="use_default" value="1" @checked(old('use_default') || false) data-import-default>
                    <span>
                        <b>Ablage-Datei verwenden</b>
                        <em>{{ $defaultPath }}</em>
                        <i>{{ $defaultExists ? 'Gefunden' : 'Noch nicht vorhanden' }}</i>
                    </span>
                </label>

                <label class="import-option is-ready">
                    <input type="checkbox" name="geocode" value="1" @checked(old('geocode', true))>
                    <span>
                        <b>Adressen auf die Karte geocodieren</b>
                        <em>PLZ/Ort/Strasse → Lat/Lng (Google Maps oder OpenStreetMap)</em>
                        <i>Empfohlen</i>
                    </span>
                </label>

                <div class="import-form__foot">
                    <button type="submit" class="btn" data-import-submit>Import starten</button>
                    <p>Bereits vorhandene E-Mails und Firmennamen werden aktualisiert (Upsert). Auch Listen ohne Headerzeile werden erkannt.</p>
                </div>
            </form>
        </section>

        <aside class="admin-card admin-card--side">
            <div class="admin-card__head">
                <h2>Erkannte Spalten</h2>
                <p>Diese Header-Namen werden gemappt.</p>
            </div>
            <ul class="import-keys">
                <li><span>Firma / Name</span><code>company</code></li>
                <li><span>E-Mail</span><code>email</code></li>
                <li><span>Telefon</span><code>phone</code></li>
                <li><span>Website</span><code>website · url</code></li>
                <li><span>Logo-URL</span><code>logo · logo_url</code></li>
                <li><span>Adresse</span><code>adresse · address</code></li>
                <li><span>PLZ · Ort · Kanton</span><code>plz · ort · kanton</code></li>
                <li><span>Ansprechperson</span><code>ansprechperson</code></li>
                <li><span>Fachgruppe</span><code>gruppe · kategorie</code></li>
                <li><span>Kauf / Verkauf</span><code>buy · sell</code></li>
            </ul>
            <p class="field-hint" style="margin:0 1.25rem 1.15rem;">Ohne Header (KMU Next / Deal Suite) werden Spalten automatisch erkannt.</p>
        </aside>
    </div>

    <section class="admin-card" style="margin-top:1.15rem;">
        <div class="admin-card__head admin-card__head--row">
            <div>
                <h2>Import-Historie</h2>
                <p>Letzte Läufe — Details öffnen sich in einer klaren Übersicht.</p>
            </div>
        </div>

        <div class="import-history" data-import-history>
            @if ($runs->isEmpty())
                <div class="import-history__empty" data-import-empty>Noch keine Imports durchgeführt.</div>
            @else
                @foreach ($runs as $run)
                    @php $st = $statusMap[$run->status] ?? ['label' => $run->status, 'pill' => 'muted']; @endphp
                    <article class="import-run" data-run-id="{{ $run->id }}">
                        <div class="import-run__main">
                            <div class="import-run__id">#{{ $run->id }}</div>
                            <div class="import-run__copy">
                                <strong>{{ $run->filename ?: '—' }}</strong>
                                <span>{{ $run->user->name ?? 'System' }} · {{ optional($run->finished_at ?? $run->created_at)->format('d.m.Y H:i') }}</span>
                            </div>
                            <span class="pill pill--{{ $st['pill'] }}">{{ $st['label'] }}</span>
                        </div>
                        <div class="import-run__stats">
                            <div><em>Neu</em><b>{{ $run->rows_created }}</b></div>
                            <div><em>Update</em><b>{{ $run->rows_updated }}</b></div>
                            <div><em>Skip</em><b>{{ $run->rows_skipped }}</b></div>
                            <div><em>Fehler</em><b>{{ $run->rows_failed }}</b></div>
                            <div><em>Total</em><b>{{ $run->rows_total }}</b></div>
                        </div>
                        <div class="import-run__actions">
                            <button type="button" class="btn btn--ghost btn--small" data-import-details="{{ $run->id }}">
                                Details
                            </button>
                        </div>
                    </article>
                @endforeach
            @endif
        </div>
    </section>
</div>

{{-- Loader overlay --}}
<div class="import-loader" data-import-loader hidden aria-live="polite" aria-busy="true">
    <div class="import-loader__card">
        <div class="import-loader__ring" aria-hidden="true">
            <svg viewBox="0 0 80 80" width="80" height="80">
                <circle class="import-loader__track" cx="40" cy="40" r="32"></circle>
                <circle class="import-loader__bar" cx="40" cy="40" r="32" data-loader-bar></circle>
            </svg>
            <span class="import-loader__pct" data-loader-pct>0%</span>
        </div>
        <h3 data-loader-title>Import wird vorbereitet…</h3>
        <p data-loader-text>Datei wird gelesen und Zeilen werden gemappt.</p>
        <ul class="import-loader__steps" data-loader-steps>
            <li data-step="1" class="is-on">Datei hochladen</li>
            <li data-step="2">Spalten erkennen &amp; Upsert</li>
            <li data-step="3">Adressen geocodieren</li>
            <li data-step="4">Ergebnis speichern</li>
        </ul>
    </div>
</div>

{{-- Details modal --}}
<div class="import-modal" data-import-modal hidden>
    <div class="import-modal__backdrop" data-import-modal-close></div>
    <div class="import-modal__panel" role="dialog" aria-modal="true" aria-labelledby="importModalTitle">
        <header class="import-modal__head">
            <div>
                <p class="page-kicker">Import-Lauf</p>
                <h2 id="importModalTitle" data-modal-title>Details</h2>
            </div>
            <button type="button" class="btn btn--ghost btn--small" data-import-modal-close>Schliessen</button>
        </header>
        <div class="import-modal__body">
            <div class="import-modal__meta" data-modal-meta></div>
            <div class="import-modal__stats" data-modal-stats></div>
            <div class="import-modal__errors" data-modal-errors>
                <h3>Hinweise &amp; Fehler</h3>
                <div class="import-modal__error-list" data-modal-error-list></div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var page = document.querySelector('[data-import-page]');
    if (!page) return;

    var form = page.querySelector('[data-import-form]');
    var drop = page.querySelector('[data-import-drop]');
    var input = page.querySelector('[data-import-file]');
    var idle = page.querySelector('[data-import-idle]');
    var selected = page.querySelector('[data-import-selected]');
    var nameEl = page.querySelector('[data-import-filename]');
    var sizeEl = page.querySelector('[data-import-filesize]');
    var clearBtn = page.querySelector('[data-import-clear]');
    var fileError = page.querySelector('[data-import-file-error]');
    var submitBtn = page.querySelector('[data-import-submit]');
    var defaultCb = page.querySelector('[data-import-default]');
    var flash = page.querySelector('[data-import-flash]');
    var history = page.querySelector('[data-import-history]');
    var empty = page.querySelector('[data-import-empty]');
    var loader = document.querySelector('[data-import-loader]');
    var modal = document.querySelector('[data-import-modal]');
    var csrf = document.querySelector('meta[name="csrf-token"]');
    var token = csrf ? csrf.getAttribute('content') : '';
    var importUrl = page.getAttribute('data-import-url');
    var runUrlTpl = page.getAttribute('data-run-url-template');
    var progressTimer = null;

    function formatBytes(n) {
        if (!n && n !== 0) return '';
        if (n < 1024) return n + ' B';
        if (n < 1024 * 1024) return (n / 1024).toFixed(1) + ' KB';
        return (n / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function showFile(file) {
        if (!file) {
            idle.hidden = false;
            selected.hidden = true;
            nameEl.textContent = '—';
            sizeEl.textContent = '';
            drop.classList.remove('has-file');
            return;
        }
        idle.hidden = true;
        selected.hidden = false;
        nameEl.textContent = file.name;
        sizeEl.textContent = formatBytes(file.size);
        drop.classList.add('has-file');
        if (fileError) {
            fileError.hidden = true;
            fileError.textContent = '';
        }
    }

    function assignFile(file) {
        if (!file) return;
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (['xlsx', 'xls', 'csv', 'txt'].indexOf(ext) === -1) {
            if (fileError) {
                fileError.hidden = false;
                fileError.textContent = 'Bitte XLSX, XLS oder CSV wählen.';
            }
            return;
        }
        try {
            var dt = new DataTransfer();
            dt.items.add(file);
            input.files = dt.files;
        } catch (e) {
            // Fallback: some browsers block programmatic assign — still show UI; user may re-pick.
        }
        showFile(file);
        if (defaultCb) defaultCb.checked = false;
    }

    function clearFile(e) {
        if (e) e.preventDefault();
        input.value = '';
        showFile(null);
    }

    // Click zone opens picker (except clear button)
    drop.addEventListener('click', function (e) {
        if (e.target.closest('[data-import-clear]')) return;
        input.click();
    });
    drop.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            input.click();
        }
    });

    input.addEventListener('change', function () {
        var file = input.files && input.files[0];
        showFile(file || null);
        if (file && defaultCb) defaultCb.checked = false;
    });

    if (clearBtn) clearBtn.addEventListener('click', clearFile);

    ;['dragenter', 'dragover'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) {
            e.preventDefault();
            e.stopPropagation();
            drop.classList.add('is-dragover');
        });
    });
    ;['dragleave', 'dragend', 'drop'].forEach(function (ev) {
        drop.addEventListener(ev, function (e) {
            e.preventDefault();
            e.stopPropagation();
            if (ev !== 'drop') drop.classList.remove('is-dragover');
        });
    });
    drop.addEventListener('drop', function (e) {
        drop.classList.remove('is-dragover');
        var files = e.dataTransfer && e.dataTransfer.files;
        if (files && files[0]) assignFile(files[0]);
    });

    // Prevent browser navigating away when dropping outside
    ;['dragover', 'drop'].forEach(function (ev) {
        window.addEventListener(ev, function (e) {
            if (e.target.closest && e.target.closest('[data-import-drop]')) return;
            e.preventDefault();
        });
    });

    function setFlash(type, message) {
        if (!flash) return;
        flash.hidden = false;
        flash.className = 'import-flash import-flash--' + type;
        flash.textContent = message;
        flash.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function setLoader(on) {
        if (!loader) return;
        loader.hidden = !on;
        document.body.classList.toggle('is-importing', on);
        if (!on && progressTimer) {
            clearInterval(progressTimer);
            progressTimer = null;
        }
    }

    function setProgress(pct, title, text, step) {
        var bar = loader.querySelector('[data-loader-bar]');
        var pctEl = loader.querySelector('[data-loader-pct]');
        var titleEl = loader.querySelector('[data-loader-title]');
        var textEl = loader.querySelector('[data-loader-text]');
        var circumference = 2 * Math.PI * 32;
        pct = Math.max(0, Math.min(100, pct));
        if (bar) {
            bar.style.strokeDasharray = String(circumference);
            bar.style.strokeDashoffset = String(circumference * (1 - pct / 100));
        }
        if (pctEl) pctEl.textContent = Math.round(pct) + '%';
        if (title && titleEl) titleEl.textContent = title;
        if (text && textEl) textEl.textContent = text;
        loader.querySelectorAll('[data-step]').forEach(function (li) {
            var n = parseInt(li.getAttribute('data-step'), 10);
            li.classList.toggle('is-on', n <= step);
            li.classList.toggle('is-done', n < step);
        });
    }

    function startFakeProgress() {
        var pct = 4;
        var step = 1;
        setProgress(pct, 'Import gestartet', 'Datei wird hochgeladen…', step);
        progressTimer = setInterval(function () {
            if (pct < 28) {
                pct += 2.2; step = 1;
                setProgress(pct, 'Datei hochladen', 'Übertragung läuft…', step);
            } else if (pct < 58) {
                pct += 1.4; step = 2;
                setProgress(pct, 'Zeilen verarbeiten', 'Spalten erkennen, Upsert nach E-Mail / Firma…', step);
            } else if (pct < 86) {
                pct += 0.7; step = 3;
                setProgress(pct, 'Geocoding', 'Adressen werden auf die Karte gesetzt…', step);
            } else if (pct < 94) {
                pct += 0.25; step = 4;
                setProgress(pct, 'Abschluss', 'Ergebnis wird gespeichert…', step);
            }
        }, 280);
    }

    function statusMeta(status) {
        if (status === 'completed') return { label: 'Abgeschlossen', pill: 'success' };
        if (status === 'failed') return { label: 'Fehlgeschlagen', pill: 'danger' };
        if (status === 'running') return { label: 'Läuft', pill: 'warning' };
        return { label: status || '—', pill: 'muted' };
    }

    function buildRunCard(run) {
        var st = statusMeta(run.status);
        var el = document.createElement('article');
        el.className = 'import-run is-new';
        el.setAttribute('data-run-id', String(run.id));
        el.innerHTML =
            '<div class="import-run__main">' +
                '<div class="import-run__id">#' + run.id + '</div>' +
                '<div class="import-run__copy">' +
                    '<strong></strong>' +
                    '<span></span>' +
                '</div>' +
                '<span class="pill pill--' + st.pill + '">' + st.label + '</span>' +
            '</div>' +
            '<div class="import-run__stats">' +
                '<div><em>Neu</em><b>' + run.rows_created + '</b></div>' +
                '<div><em>Update</em><b>' + run.rows_updated + '</b></div>' +
                '<div><em>Skip</em><b>' + run.rows_skipped + '</b></div>' +
                '<div><em>Fehler</em><b>' + run.rows_failed + '</b></div>' +
                '<div><em>Total</em><b>' + run.rows_total + '</b></div>' +
            '</div>' +
            '<div class="import-run__actions">' +
                '<button type="button" class="btn btn--ghost btn--small" data-import-details="' + run.id + '">Details</button>' +
            '</div>';
        el.querySelector('.import-run__copy strong').textContent = run.filename || '—';
        el.querySelector('.import-run__copy span').textContent = (run.user || 'System') + ' · ' + (run.finished_at || '');
        return el;
    }

    function prependRun(run) {
        if (!history) return;
        if (empty) empty.remove();
        var card = buildRunCard(run);
        history.insertBefore(card, history.firstChild);
        setTimeout(function () { card.classList.remove('is-new'); }, 1200);
    }

    function openModal(run) {
        if (!modal) return;
        modal.hidden = false;
        document.body.classList.add('is-modal-open');
        modal.querySelector('[data-modal-title]').textContent = run.filename || ('Import #' + run.id);
        var st = statusMeta(run.status);
        modal.querySelector('[data-modal-meta]').innerHTML =
            '<div><em>Status</em><span class="pill pill--' + st.pill + '">' + st.label + '</span></div>' +
            '<div><em>Benutzer</em><span>' + (run.user || 'System') + '</span></div>' +
            '<div><em>Gestartet</em><span>' + (run.started_at || '—') + '</span></div>' +
            '<div><em>Beendet</em><span>' + (run.finished_at || '—') + '</span></div>' +
            (run.duration_sec != null ? '<div><em>Dauer</em><span>' + run.duration_sec + ' s</span></div>' : '') +
            '<div><em>Geocodiert</em><span>' + (run.geocoded || 0) + '</span></div>';

        modal.querySelector('[data-modal-stats]').innerHTML =
            '<div class="import-modal__stat"><b>' + run.rows_created + '</b><span>Neu</span></div>' +
            '<div class="import-modal__stat"><b>' + run.rows_updated + '</b><span>Aktualisiert</span></div>' +
            '<div class="import-modal__stat"><b>' + run.rows_skipped + '</b><span>Übersprungen</span></div>' +
            '<div class="import-modal__stat"><b>' + run.rows_failed + '</b><span>Fehler</span></div>' +
            '<div class="import-modal__stat"><b>' + run.rows_total + '</b><span>Total</span></div>';

        var list = modal.querySelector('[data-modal-error-list]');
        var errors = Array.isArray(run.errors) ? run.errors : [];
        if (!errors.length) {
            list.innerHTML = '<p class="import-modal__ok">Keine Hinweise — Import ohne Meldungen.</p>';
        } else {
            list.innerHTML = errors.map(function (err) {
                var row = err && err.row ? '<span class="import-modal__row">Zeile ' + err.row + '</span>' : '';
                var msg = (err && err.message) ? String(err.message) : '';
                return '<div class="import-modal__err">' + row + '<p></p></div>';
            }).join('');
            Array.prototype.forEach.call(list.querySelectorAll('.import-modal__err p'), function (p, i) {
                p.textContent = (errors[i] && errors[i].message) ? errors[i].message : '';
            });
        }
    }

    function closeModal() {
        if (!modal) return;
        modal.hidden = true;
        document.body.classList.remove('is-modal-open');
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-import-details]');
        if (btn) {
            var id = btn.getAttribute('data-import-details');
            var url = runUrlTpl.replace('__ID__', id);
            btn.disabled = true;
            fetch(url, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.json(); }).then(function (data) {
                btn.disabled = false;
                if (data && data.ok && data.run) openModal(data.run);
            }).catch(function () {
                btn.disabled = false;
                setFlash('error', 'Details konnten nicht geladen werden.');
            });
            return;
        }
        if (e.target.closest('[data-import-modal-close]')) closeModal();
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeModal();
    });

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var hasFile = input.files && input.files[0];
        var useDefault = defaultCb && defaultCb.checked;
        if (!hasFile && !useDefault) {
            setFlash('error', 'Bitte eine Datei wählen oder die Ablage-Datei aktivieren.');
            return;
        }

        var fd = new FormData(form);
        fd.set('ajax', '1');
        submitBtn.disabled = true;
        setLoader(true);
        startFakeProgress();

        fetch(importUrl, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token
            },
            body: fd,
            credentials: 'same-origin'
        }).then(function (res) {
            return res.json().then(function (data) {
                return { ok: res.ok, status: res.status, data: data };
            }).catch(function () {
                return { ok: false, status: res.status, data: { message: 'Ungültige Server-Antwort.' } };
            });
        }).then(function (result) {
            if (progressTimer) clearInterval(progressTimer);
            setProgress(100, 'Fertig', result.data && result.data.message ? result.data.message : 'Import beendet.', 4);
            setTimeout(function () {
                setLoader(false);
                submitBtn.disabled = false;
                if (result.ok && result.data && result.data.ok) {
                    setFlash('success', result.data.message || 'Import abgeschlossen.');
                    if (result.data.run) prependRun(result.data.run);
                    clearFile();
                } else {
                    setFlash('error', (result.data && result.data.message) || 'Import fehlgeschlagen.');
                }
            }, 480);
        }).catch(function (err) {
            if (progressTimer) clearInterval(progressTimer);
            setLoader(false);
            submitBtn.disabled = false;
            setFlash('error', 'Netzwerkfehler beim Import. Bitte erneut versuchen.');
            console.error(err);
        });
    });
})();
</script>
@endpush
