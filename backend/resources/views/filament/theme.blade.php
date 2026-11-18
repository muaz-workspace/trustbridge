{{--
    TrustBridge admin theme: the same look as the Android app (ui/theme/Theme.kt).
      navy -> blue -> teal gradient for headers, white rounded cards on a light grey background.
    Plain CSS added to every admin page by AdminPanelProvider (renderHook HEAD_END), so no build step (npm) is needed.
    Colours match the app: Navy #0B1F4B, Blue #1D4ED8, Teal #0E9F9A. Reviewer / Finance accounts get violet / green (RoleTheme).
--}}
<script>
    // First visit: start with the slim icon menu (Filament remembers the choice after the admin clicks ☰).
    try {
        if (localStorage.getItem('filament:sidebar:desktop_open') === null) {
            localStorage.setItem('filament:sidebar:desktop_open', 'false');
            localStorage.setItem('filament:sidebar:open', 'false');
        }
    } catch (e) {}
</script>
@php($tbRole = \App\Filament\Support\RoleTheme::current())
<style>
    /* Colours change per staff role (App\Filament\Support\RoleTheme): Super = blue, Reviewer = violet, Finance = green.
       --primary-* = Filament's own button / link / tab colour; printed after Filament's, so this one wins. */
    :root {
        --tb-navy: #0B1F4B;
        --tb-blue: {{ $tbRole['accent'] }};
        --tb-teal: #0E9F9A;
        --tb-grad: {{ $tbRole['grad'] }};
        --tb-soft: {{ $tbRole['soft'] }};
        --tb-dark-soft: {{ $tbRole['dark_soft'] }};
        --tb-glow: {{ $tbRole['glow'] }};
        {{ \App\Filament\Support\RoleTheme::primaryCssVariables() }}
        --tb-bg: #F3F5FA;
        --tb-card: #FFFFFF;
        --tb-text: #0F172A;
        --tb-muted: #5B6478;
        --tb-line: #E1E6EF;
        --tb-shadow: 0 1px 2px rgba(15, 23, 42, .04), 0 8px 24px rgba(15, 23, 42, .06);
        --tb-radius: 22px;
    }
    .dark {
        --tb-bg: #0B1220;
        --tb-card: #141E33;
        --tb-text: #E5E9F2;
        --tb-muted: #94A0B8;
        --tb-line: #263350;
        --tb-shadow: 0 1px 2px rgba(0, 0, 0, .3), 0 8px 24px rgba(0, 0, 0, .25);
    }

    /* ---------- Page background ---------- */
    .fi-body, .fi-layout, .fi-main-ctn { background: var(--tb-bg) !important; }
    .fi-header-heading { font-weight: 800; letter-spacing: -.02em; }

    /* ---------- Top bar = the app's gradient header ---------- */
    .fi-topbar {
        background: var(--tb-grad) !important;
        border: 0 !important;
        box-shadow: 0 4px 18px rgba(11, 31, 75, .25) !important;
    }
    .fi-topbar .fi-icon-btn, .fi-topbar .fi-icon-btn svg { color: #fff !important; }
    .fi-topbar .fi-input-wrp {
        background: rgba(255, 255, 255, .14) !important;
        box-shadow: none !important;
        border: 1px solid rgba(255, 255, 255, .22) !important;
        border-radius: 999px !important;
    }
    .fi-topbar .fi-input-wrp input { color: #fff !important; }
    .fi-topbar .fi-input-wrp input::placeholder { color: rgba(255, 255, 255, .75) !important; }
    .fi-topbar .fi-input-wrp svg { color: rgba(255, 255, 255, .85) !important; }
    .fi-topbar .fi-avatar { box-shadow: 0 0 0 2px #fff; }

    /* ---------- Logo ---------- */
    .tb-brand { display: flex; align-items: center; gap: .6rem; }
    .tb-brand-mark {
        width: 2.25rem; height: 2.25rem; border-radius: 999px;
        display: grid; place-items: center;
        background: rgba(255, 255, 255, .16);
    }
    .tb-brand-mark svg { width: 1.3rem; height: 1.3rem; color: #fff; }
    .tb-brand-name { font-weight: 800; font-size: 1.15rem; letter-spacing: -.02em; color: #fff; }
    .tb-brand-tag {
        font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .06em;
        padding: .15rem .55rem; border-radius: 999px; color: #fff; background: rgba(255, 255, 255, .18);
    }
    /* On light backgrounds (login card, mobile sidebar) the logo turns blue */
    .fi-simple-layout .tb-brand-mark, .fi-sidebar .tb-brand-mark { background: var(--tb-grad); }
    .fi-simple-layout .tb-brand-name, .fi-sidebar .tb-brand-name { color: var(--tb-text); }
    .fi-simple-layout .tb-brand-tag, .fi-sidebar .tb-brand-tag { color: var(--tb-blue); background: var(--tb-soft); }
    .dark .fi-simple-layout .tb-brand-tag, .dark .fi-sidebar .tb-brand-tag { color: var(--tb-soft); background: var(--tb-dark-soft); }

    /* ---------- Sidebar ---------- */
    .fi-sidebar { background: var(--tb-bg) !important; }
    .fi-sidebar-item-btn { border-radius: 14px !important; padding-top: .6rem !important; padding-bottom: .6rem !important; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: var(--tb-card) !important;
        box-shadow: var(--tb-shadow);
    }
    .fi-sidebar-item.fi-active .fi-sidebar-item-label { font-weight: 700; }

    /* ---------- Collapsed menu = icon rail (sidebarCollapsibleOnDesktop) ---------- */
    .fi-sidebar { border-right: 1px solid var(--tb-line); transition: width .2s ease; }
    .fi-sidebar-item-btn .fi-icon, .fi-sidebar-item-btn svg { transition: transform .15s ease; }
    .fi-sidebar-item-btn:hover .fi-icon, .fi-sidebar-item-btn:hover svg { transform: scale(1.12); }
    /* closed (icons only): 48x48 tiles with the icon in the middle; the active page gets the brand gradient */
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-btn {
        position: relative; justify-content: center;
        width: 48px; height: 48px; margin: 0 auto; padding: 0 !important;
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn {
        background: var(--tb-grad) !important; box-shadow: 0 8px 18px rgba(var(--tb-glow), .3);
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn svg { color: #fff !important; }
    /* counts = phone-style notification bubble on the tile's top-right corner, outside the icon */
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn {
        display: flex !important; position: absolute; top: -5px; right: -7px; pointer-events: none;
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge {
        min-width: 18px; height: 18px; padding: 0 5px; justify-content: center;
        font-size: 10px; font-weight: 800; line-height: 18px;
        color: #fff !important; background: var(--tb-blue) !important;
        box-shadow: 0 0 0 2px var(--tb-bg) !important; /* ring in the page colour separates it from the icon */
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge.fi-color-danger { background: #B91C1C !important; }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge.fi-color-warning { background: #B45309 !important; }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge * { color: #fff !important; }

    /* ---------- Cards: sections, tables, charts ---------- */
    .fi-section:not(.fi-section-not-contained), .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-sc-tabs {
        background: var(--tb-card) !important;
        border-radius: var(--tb-radius) !important;
        box-shadow: var(--tb-shadow) !important;
        border: 0 !important;
        --tw-ring-shadow: 0 0 #0000 !important;
    }
    .fi-section-header-heading { font-weight: 700; }
    .fi-ta-ctn { overflow: hidden; }
    .fi-btn { border-radius: 999px !important; }
    .fi-modal-window { border-radius: 26px !important; }
    .fi-badge { border-radius: 999px !important; }

    /* ---------- Login page = the app's login screen ---------- */
    .fi-simple-layout { background: var(--tb-grad) !important; min-height: 100vh; }
    .fi-simple-main {
        border-radius: 28px !important;
        box-shadow: 0 30px 60px rgba(11, 31, 75, .35) !important;
        --tw-ring-shadow: 0 0 #0000 !important;
    }
    .fi-simple-header-heading { font-weight: 800; letter-spacing: -.02em; }

    /* ---------- Every other page: the title area is a gradient header (like the app's GradientHeader) ----------
       Content under the title comes from App\Filament\Support\Hero (avatar, pills, numbers). */
    .fi-page:not(.tb-dashboard) .fi-header {
        position: relative; overflow: hidden;
        background: var(--tb-grad); color: #fff;
        border-radius: 28px; padding: 1.5rem 1.75rem;
        box-shadow: 0 18px 40px rgba(var(--tb-glow), .22);
        flex-wrap: wrap; align-items: flex-start; gap: 1rem;
    }
    .fi-page:not(.tb-dashboard) .fi-header::after {
        content: ""; position: absolute; right: -90px; top: -120px; pointer-events: none;
        width: 320px; height: 320px; border-radius: 999px; background: rgba(255, 255, 255, .07);
    }
    .fi-header > div:first-child { flex: 1 1 auto; width: 100%; min-width: 0; position: relative; z-index: 1; }
    .fi-header .fi-header-heading { color: #fff !important; font-size: 1.85rem; }
    .fi-header .fi-header-subheading { color: rgba(255, 255, 255, .9) !important; margin-top: .4rem; max-width: none !important; }
    .fi-header .fi-breadcrumbs * { color: rgba(255, 255, 255, .72) !important; }
    .fi-header .fi-breadcrumbs a:hover { color: #fff !important; }

    /* Header buttons: white pills with coloured text, so they stand out on the gradient.
       Wide screens: pinned top-right, so the numbers below the title can use the full width. */
    .fi-header .fi-header-actions-ctn { position: relative; z-index: 1; }
    @media (min-width: 1100px) {
        .fi-page:not(.tb-dashboard) .fi-header > div:first-child { flex-basis: 100%; }
        .fi-page:not(.tb-dashboard) .fi-header .fi-header-actions-ctn {
            position: absolute; top: 1.4rem; right: 1.75rem; z-index: 2;
        }
        /* keep the title and pills clear of the buttons (the numbers row goes full width) */
        .fi-header:has(.fi-header-actions-ctn) .fi-breadcrumbs,
        .fi-header:has(.fi-header-actions-ctn) .fi-header-heading,
        .fi-header:has(.fi-header-actions-ctn) .tb-ph { max-width: calc(100% - 400px); }
    }
    .fi-header .fi-btn {
        background: #fff !important; color: var(--tb-navy) !important;
        box-shadow: 0 4px 14px rgba(11, 31, 75, .25) !important; --tw-ring-shadow: 0 0 #0000 !important;
    }
    .fi-header .fi-btn:hover { background: #EEF2FF !important; }
    .fi-header .fi-btn svg, .fi-header .fi-btn .fi-icon { color: inherit !important; }
    .fi-header .fi-btn.fi-color-danger { color: #B91C1C !important; }
    .fi-header .fi-btn.fi-color-success { color: #15803D !important; }
    .fi-header .fi-btn.fi-color-warning { color: #B45309 !important; }
    .fi-header .fi-btn.fi-color-primary { color: var(--tb-blue) !important; }

    .tb-ph { display: flex; align-items: center; gap: 1rem; margin-top: .15rem; }
    .tb-ph-avatar {
        width: 3.75rem; height: 3.75rem; border-radius: 999px; flex: none; overflow: hidden;
        display: grid; place-items: center; font-size: 1.5rem; font-weight: 800;
        background: rgba(255, 255, 255, .16); box-shadow: 0 0 0 3px #fff;
    }
    .tb-ph-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .tb-ph-body { display: flex; flex-direction: column; gap: .55rem; min-width: 0; }
    .tb-ph-text { font-size: .95rem; opacity: .9; }
    .tb-ph-pills { display: flex; flex-wrap: wrap; gap: .4rem; }
    .tb-ph-pill { padding: .25rem .7rem; border-radius: 999px; font-size: .78rem; font-weight: 700; }
    .tb-ph-pill-white { background: rgba(255, 255, 255, .16); color: #fff; }
    .tb-ph-pill-gray { background: rgba(255, 255, 255, .22); color: #fff; }
    .tb-ph-pill-green { background: #DCF5E3; color: #15803D; }
    .tb-ph-pill-amber { background: #FDEBD3; color: #B45309; }
    .tb-ph-pill-red { background: #FDE2E2; color: #B91C1C; }
    .tb-ph-pill-blue { background: #DCE6FF; color: #1D4ED8; }
    .tb-ph-stats {
        display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .75rem; margin-top: 1.1rem;
    }
    .tb-ph-stats .tb-hero-stat { display: flex; flex-direction: column; color: #fff; }
    .tb-ph-stats .tb-hero-stat-value { font-size: 1.2rem; }

    /* ---------- Tabs = the app's segmented buttons ---------- */
    .fi-sc-tabs > .fi-tabs, .fi-tabs { gap: .35rem; }
    .fi-tabs-item { border-radius: 999px !important; }
    .fi-tabs-item.fi-active { background: #D5F5F2 !important; }
    .fi-tabs-item.fi-active .fi-tabs-item-label, .fi-tabs-item.fi-active svg { color: #00413E !important; }
    .dark .fi-tabs-item.fi-active { background: #0F4C49 !important; }
    .dark .fi-tabs-item.fi-active .fi-tabs-item-label, .dark .fi-tabs-item.fi-active svg { color: #D5F5F2 !important; }

    /* Cards inside cards (sections inside tabs): flat with a thin line, not another shadow */
    .fi-sc-tabs .fi-section:not(.fi-section-not-contained),
    .fi-section .fi-section:not(.fi-section-not-contained) {
        box-shadow: none !important; border: 1px solid var(--tb-line) !important; border-radius: 18px !important;
    }

    /* ---------- Tables ---------- */
    .fi-ta-header-cell { background: #F7F9FC; }
    .dark .fi-ta-header-cell { background: rgba(255, 255, 255, .03); }
    .fi-ta-header-cell, .fi-ta-header-cell * {
        font-size: .72rem !important; text-transform: uppercase; letter-spacing: .05em; color: var(--tb-muted) !important;
    }
    .fi-ta-row { transition: background .12s ease; }
    .fi-ta-row:hover { background: #F5F8FF !important; }
    .dark .fi-ta-row:hover { background: rgba(255, 255, 255, .03) !important; }

    /* ---------- Detail pages: muted labels, like the app's info rows ---------- */
    .fi-in-entry-label { color: var(--tb-muted) !important; font-size: .8rem !important; }

    @media (max-width: 600px) {
        .fi-page:not(.tb-dashboard) .fi-header { padding: 1.25rem; border-radius: 24px; }
        .fi-header .fi-header-heading { font-size: 1.45rem; }
        .tb-ph-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .6rem; }
        .tb-ph-stats .tb-hero-stat-value { font-size: 1rem; }
    }

    /* ---------- Dashboard: hero (AdminHero) ---------- */
    .tb-hero {
        position: relative; overflow: hidden;
        background: var(--tb-grad); color: #fff;
        border-radius: 28px; padding: 1.75rem;
        box-shadow: 0 18px 40px rgba(var(--tb-glow), .25);
    }
    .tb-hero::after { /* soft circle, for depth */
        content: ""; position: absolute; right: -80px; top: -110px;
        width: 320px; height: 320px; border-radius: 999px; background: rgba(255, 255, 255, .07);
    }
    .tb-hero-top { display: flex; align-items: center; gap: 1rem; }
    .tb-hero-logo {
        width: 3.25rem; height: 3.25rem; border-radius: 999px; flex: none;
        display: grid; place-items: center; background: rgba(255, 255, 255, .16);
    }
    .tb-hero-logo svg { width: 1.8rem; height: 1.8rem; color: #fff; }
    .tb-hero-greeting { font-size: 1rem; opacity: .85; }
    .tb-hero-name { font-size: 1.85rem; font-weight: 800; letter-spacing: -.02em; line-height: 1.15; }
    .tb-pill {
        display: inline-flex; align-items: center; gap: .35rem; margin-top: 1rem;
        padding: .35rem .8rem; border-radius: 999px;
        background: rgba(255, 255, 255, .16); font-size: .8rem; font-weight: 700;
    }
    .tb-pill svg { width: 1rem; height: 1rem; }
    .tb-hero-job { display: inline-block; margin: 1rem 0 0 .5rem; font-size: .85rem; opacity: .85; }
    .tb-hero-stats {
        position: relative; z-index: 1;
        display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: .85rem; margin-top: 1.25rem;
    }
    .tb-hero-stat { background: rgba(255, 255, 255, .12); border-radius: 18px; padding: .9rem 1rem; min-width: 0; }
    .tb-hero-stat-value { font-size: 1.4rem; font-weight: 800; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .tb-hero-stat-label { font-size: .78rem; opacity: .8; margin-top: .15rem; }
    @media (max-width: 900px) { .tb-hero-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 600px) {
        .tb-hero { padding: 1.25rem; border-radius: 24px; }
        .tb-hero-name { font-size: 1.45rem; }
        .tb-hero-stats { gap: .6rem; }
        .tb-hero-stat { padding: .75rem .8rem; }
        .tb-hero-stat-value { font-size: 1.05rem; } /* "RM8,300.00" fits on a phone */
        .tb-action { gap: .75rem; padding: .9rem; }
        .tb-bubble { width: 2.5rem; height: 2.5rem; }
        .tb-action-btn { padding: .5rem .9rem; }
    }

    /* ---------- Dashboard: Needs your action (NeedsAction) ---------- */
    .tb-section-title {
        display: flex; align-items: center; gap: .6rem;
        font-size: 1.35rem; font-weight: 800; letter-spacing: -.02em; color: var(--tb-text);
        margin: .25rem 0 .9rem;
    }
    .tb-count {
        font-size: .8rem; font-weight: 800; color: #fff; background: var(--tb-blue);
        padding: .1rem .55rem; border-radius: 999px;
    }
    .tb-action {
        --tone: var(--tb-blue); --tone-bg: var(--tb-soft);
        display: flex; align-items: center; gap: 1rem;
        background: var(--tb-card); border-radius: 20px; padding: 1rem 1.1rem;
        box-shadow: var(--tb-shadow); border-left: 5px solid var(--tone);
        margin-bottom: .75rem; color: var(--tb-text); text-decoration: none;
        transition: transform .15s ease, box-shadow .15s ease;
    }
    a.tb-action:hover { transform: translateY(-2px); box-shadow: 0 14px 30px rgba(15, 23, 42, .1); }
    .tb-tone-blue { --tone: #1D4ED8; --tone-bg: #DCE6FF; }
    .tb-tone-red { --tone: #B91C1C; --tone-bg: #FDE2E2; }
    .tb-tone-amber { --tone: #B45309; --tone-bg: #FDEBD3; }
    .tb-tone-teal { --tone: #0E9F9A; --tone-bg: #D5F5F2; }
    .tb-tone-green { --tone: #15803D; --tone-bg: #DCF5E3; }
    .dark .tb-action { --tone-bg: rgba(255, 255, 255, .08); }
    .tb-bubble {
        width: 2.9rem; height: 2.9rem; border-radius: 999px; flex: none;
        display: grid; place-items: center; background: var(--tone-bg); color: var(--tone);
    }
    .dark .tb-bubble { color: #fff; }
    .tb-bubble svg { width: 1.5rem; height: 1.5rem; }
    .tb-action-text { display: flex; flex-direction: column; gap: .15rem; min-width: 0; flex: 1; }
    .tb-action-title { font-weight: 700; font-size: 1rem; display: flex; align-items: center; gap: .45rem; }
    .tb-action-count {
        font-size: .75rem; font-weight: 800; color: var(--tone); background: var(--tone-bg);
        padding: .05rem .5rem; border-radius: 999px;
    }
    .dark .tb-action-count { color: #fff; }
    .tb-action-sub { color: var(--tb-muted); font-size: .88rem; }
    .tb-action-wait { display: inline-flex; align-items: center; gap: .3rem; color: var(--tb-blue); font-size: .8rem; font-weight: 700; }
    .dark .tb-action-wait { color: #93B4FF; }
    .tb-action-wait svg { width: .95rem; height: .95rem; }
    .tb-action-btn {
        flex: none; font-weight: 700; font-size: .9rem;
        padding: .55rem 1.2rem; border-radius: 999px;
        background: #D5F5F2; color: #00413E;
    }
    .dark .tb-action-btn { background: #0F4C49; color: #D5F5F2; }
</style>
