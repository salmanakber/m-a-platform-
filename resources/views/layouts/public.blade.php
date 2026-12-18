<!DOCTYPE html>
<html lang="de-CH">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name'))</title>
    <meta name="description" content="@yield('meta_description', 'Das Schweizer Verzeichnis für M&A- und Unternehmensnachfolge-Experten — geprüft, kantonal, diskret.')">
    @include('partials.theme-styles')
    @stack('head')
</head>
<body class="is-public-redesign @yield('body_class')">
    <header class="site-header" id="siteHeader">
        <div class="container site-header__inner">
            <a class="site-logo" href="{{ route('home') }}">
                <img src="{{ asset('logo-nachfolge-experten/logo-nachfolge-experten.svg') }}" alt="nachfolge-experten.ch" width="44" height="40">
                <span class="site-logo__text">nachfolge-experten<span>.ch</span></span>
            </a>
            <button class="nav-toggle" type="button" aria-label="Menü" id="navToggle" aria-expanded="false">☰</button>
            <nav class="site-nav" id="siteNav" aria-label="Hauptnavigation">
                <div class="nav-drop {{ request()->routeIs('home', 'directory.*', 'experts.*') ? 'is-active' : '' }}" data-nav-drop>
                    <button type="button" class="nav-drop__trigger" aria-expanded="false" aria-haspopup="true">Experten</button>
                    <div class="nav-drop__menu" role="menu">
                        <a href="{{ route('home') }}#berater" role="menuitem">Berater</a>
                        <a href="{{ route('home') }}#juristen" role="menuitem">Juristen</a>
                        <a href="{{ route('home') }}#treuhand" role="menuitem">Treuhand</a>
                        <a href="{{ route('home') }}#ad-interim" role="menuitem">Ad Interim</a>
                        <a href="{{ route('home') }}#marktplaetze" role="menuitem">Marktplätze</a>
                        <a href="{{ route('directory.index') }}" role="menuitem">Verzeichnis</a>
                        <a href="{{ route('map.index') }}" role="menuitem">Schweiz-Karte</a>
                    </div>
                </div>
                <div class="nav-drop {{ request()->routeIs('blog.*') ? 'is-active' : '' }}" data-nav-drop>
                    <button type="button" class="nav-drop__trigger" aria-expanded="false" aria-haspopup="true">Fachbeiträge</button>
                    <div class="nav-drop__menu" role="menu">
                        <a href="{{ route('blog.index') }}" role="menuitem">Alle Fachbeiträge</a>
                        @foreach (($navArticleCategories ?? collect()) as $cat)
                            <a href="{{ route('blog.index', ['gruppe' => $cat->slug]) }}" role="menuitem">{{ $cat->name_de }}</a>
                        @endforeach
                    </div>
                </div>
                <a href="{{ route('events.index') }}" class="{{ request()->routeIs('events.*') ? 'is-active' : '' }}">Events</a>
                @auth
                    @if (auth()->user()->isExpert())
                        <a href="{{ route('expert.dashboard') }}">Mein Bereich</a>
                    @endif
                    <form action="{{ route('logout') }}" method="post" style="display:inline;margin:0;">
                        @csrf
                        <button type="submit" class="btn btn--ghost btn--small nav-auth-btn">Abmelden</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="nav-auth-link">Login</a>
                    <a class="nav-cta" href="{{ route('registration.create') }}">Als Experte anmelden ↗</a>
                @endauth
            </nav>
        </div>
    </header>

    @hasSection('hero')
        @yield('hero')
    @endif

    <main class="page-main @unless(View::hasSection('hero') || View::hasSection('flush')) page-main--padded @endunless">
        @unless (View::hasSection('hero') || View::hasSection('flush'))
            <div class="container">
                @include('partials.flash')
            </div>
        @endunless
        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="container site-footer__grid">
            <div>
                <a class="site-logo site-logo--footer" href="{{ route('home') }}">
                    <img src="{{ asset('logo-nachfolge-experten/logo-nachfolge-experten.svg') }}" alt="" width="36" height="32">
                    <span class="site-logo__text">nachfolge-experten<span>.ch</span></span>
                </a>
                <p>Das Schweizer Verzeichnis für M&A- und Nachfolge-Experten — geprüft und kantonal. Eine Initiative der KMU Beratungen GmbH, Sarnen.</p>
            </div>
            <div>
                <h4>Kontakt</h4>
                <span style="display:block;color:inherit;opacity:0.85;font-size:0.9rem;line-height:1.55;">{!! nl2br(e($footerContactLines ?? "nachfolge-experten.ch\nBrünigstrasse 144\n6060 Sarnen")) !!}</span>
                @php $footerMail = $footerContactEmail ?? 'kontakt@nachfolge-experten.ch'; @endphp
                <a href="mailto:{{ $footerMail }}">{{ $footerMail }}</a>
            </div>
            <div>
                <h4>Entdecken</h4>
                <a href="{{ route('home') }}#berater">Berater</a>
                <a href="{{ route('home') }}#juristen">Juristen</a>
                <a href="{{ route('home') }}#treuhand">Treuhand</a>
                <a href="{{ route('home') }}#ad-interim">Ad Interim</a>
                <a href="{{ route('home') }}#marktplaetze">Marktplätze</a>
                <a href="{{ route('directory.index') }}">Verzeichnis</a>
                <a href="{{ route('blog.index') }}">Fachbeiträge</a>
                @foreach (($navArticleCategories ?? collect()) as $cat)
                    <a class="site-footer__sub" href="{{ route('blog.index', ['gruppe' => $cat->slug]) }}">{{ $cat->name_de }}</a>
                @endforeach
                <a href="{{ route('events.index') }}">Events</a>
                <a href="{{ route('map.index') }}">Schweiz-Karte</a>
                <a href="{{ route('cantons.index') }}">Kantone</a>
            </div>
            <div>
                <h4>Rechtliches</h4>
                <a href="{{ route('legal.impressum') }}">Impressum</a>
                <a href="{{ route('legal.datenschutz') }}">Datenschutz</a>
                <a href="{{ route('legal.agb') }}">AGB</a>
            </div>
        </div>
        <div class="container site-footer__bottom">
            <span>© {{ date('Y') }} nachfolge-experten.ch</span>
            <span>Schweiz · M&A · Nachfolge</span>
            <a class="site-footer__credit" href="https://hindaralabs.com/" target="_blank" rel="noopener">
                <img src="{{ asset('hindara-labs/logo.png') }}" alt="" width="16" height="14">
                <span>Erstellt von Hindara Labs</span>
            </a>
        </div>
    </footer>

    <script>
        (function () {
            var header = document.getElementById('siteHeader');
            var toggle = document.getElementById('navToggle');
            var nav = document.getElementById('siteNav');

            function onScroll() {
                if (!header) return;
                header.classList.toggle('is-scrolled', window.scrollY > 12);
            }
            window.addEventListener('scroll', onScroll, { passive: true });
            onScroll();

            if (toggle && nav) {
                toggle.addEventListener('click', function (e) {
                    e.stopPropagation();
                    var open = nav.classList.toggle('is-open');
                    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                    if (!open) {
                        document.querySelectorAll('[data-nav-drop].is-open').forEach(function (drop) {
                            drop.classList.remove('is-open');
                            var ob = drop.querySelector('.nav-drop__trigger');
                            if (ob) ob.setAttribute('aria-expanded', 'false');
                        });
                    }
                });
            }

            document.querySelectorAll('[data-nav-drop]').forEach(function (drop) {
                var btn = drop.querySelector('.nav-drop__trigger');
                if (!btn) return;
                btn.addEventListener('click', function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    var willOpen = !drop.classList.contains('is-open');
                    document.querySelectorAll('[data-nav-drop].is-open').forEach(function (other) {
                        if (other !== drop) {
                            other.classList.remove('is-open');
                            var ob = other.querySelector('.nav-drop__trigger');
                            if (ob) ob.setAttribute('aria-expanded', 'false');
                        }
                    });
                    drop.classList.toggle('is-open', willOpen);
                    btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
                });
            });
            document.addEventListener('click', function (e) {
                if (e.target.closest('#siteNav') || e.target.closest('#navToggle')) return;
                if (nav) {
                    nav.classList.remove('is-open');
                    if (toggle) toggle.setAttribute('aria-expanded', 'false');
                }
                document.querySelectorAll('[data-nav-drop].is-open').forEach(function (drop) {
                    drop.classList.remove('is-open');
                    var btn = drop.querySelector('.nav-drop__trigger');
                    if (btn) btn.setAttribute('aria-expanded', 'false');
                });
            });

            function closeMobileNav() {
                if (nav) nav.classList.remove('is-open');
                if (toggle) toggle.setAttribute('aria-expanded', 'false');
                document.querySelectorAll('[data-nav-drop].is-open').forEach(function (drop) {
                    drop.classList.remove('is-open');
                    var btn = drop.querySelector('.nav-drop__trigger');
                    if (btn) btn.setAttribute('aria-expanded', 'false');
                });
            }

            function scrollToHashTarget(hash) {
                if (!hash || hash === '#') return;
                var id = hash.replace(/^#/, '');
                var el = document.getElementById(id);
                if (!el) return;
                var headerH = header ? header.getBoundingClientRect().height : 0;
                var top = el.getBoundingClientRect().top + window.pageYOffset - headerH - 12;
                window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
            }

            if (nav) {
                nav.querySelectorAll('a[href]').forEach(function (link) {
                    link.addEventListener('click', function () {
                        var href = link.getAttribute('href') || '';
                        var hashIndex = href.indexOf('#');
                        closeMobileNav();
                        if (hashIndex === -1) return;
                        var hash = href.slice(hashIndex);
                        var path = href.slice(0, hashIndex);
                        var onHome = path === '' || path === '/' || path.indexOf(window.location.pathname) !== -1
                            || href.indexOf(window.location.origin + window.location.pathname) === 0
                            || (window.location.pathname === '/' && (path === '' || path.endsWith('/')));
                        // Same-page hash: ensure scroll after menu closes.
                        if (hash.length > 1 && (path === '' || onHome || href.charAt(0) === '#')) {
                            setTimeout(function () { scrollToHashTarget(hash); }, 60);
                        }
                    });
                });
            }

            if (window.location.hash) {
                setTimeout(function () { scrollToHashTarget(window.location.hash); }, 80);
            }

            if ('IntersectionObserver' in window) {
                var revealEls = document.querySelectorAll('.reveal-on-scroll');
                if (revealEls.length) {
                    var io = new IntersectionObserver(function (entries) {
                        entries.forEach(function (entry) {
                            if (entry.isIntersecting) {
                                entry.target.classList.add('is-visible');
                                io.unobserve(entry.target);
                            }
                        });
                    }, { root: null, rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
                    revealEls.forEach(function (el) { io.observe(el); });
                }
            } else {
                document.querySelectorAll('.reveal-on-scroll').forEach(function (el) {
                    el.classList.add('is-visible');
                });
            }
        })();
    </script>
    @stack('scripts')
</body>
</html>
