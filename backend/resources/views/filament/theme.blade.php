{{--
    TrustBridge admin theme. Plain CSS added to every admin page by AdminPanelProvider (renderHook HEAD_END), no npm build.
    Same look as the public website (public/site): navy ink on warm white, hairline rules, IBM Plex Sans.

    Rules (so the panel reads like a bank's back office, not a template):
      - Navy top bar with the white logo; one plain near-white page. No cards: a section is its heading on a 2px navy
        rule, its content on hairlines, and space between sections. No gradients, no glow.
      - Lists and tables open on a 2px navy rule and continue on hairlines (like a printed ledger).
      - Shadow only on things that float above the page (modals, dropdowns): Filament's own.
      - Three corner sizes: 4px (badges), 8px (buttons, inputs, cards), 10px (login form).
      - One accent colour per staff role (RoleTheme: Admin = navy, Reviewer = violet, Finance = green):
        primary buttons, links, the current menu item and the logo tag. Nothing else.
      - Teal means "money is safe" (same as the app and website): only on the "Held by Stripe" part of the money path.
      - Status colours (green / amber / red) only for real states: verified, pending, disputed, and so on.
      - Font: IBM Plex Sans (AdminPanelProvider), amounts as small "RM" + tabular figures (partials/money.blade.php).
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
    /* --primary-* = Filament's own button / link / tab colour; printed after Filament's, so this one wins. */
    :root {
        --tb-navy: #0B1F4B;
        --tb-navy-2: #16295A;    /* top bar hover */
        --tb-on-navy: #F7F8FB;
        --tb-on-navy-muted: #B9C3DA;
        --tb-accent: {{ $tbRole['accent'] }};
        --tb-soft: {{ $tbRole['soft'] }};
        --tb-dark-soft: {{ $tbRole['dark_soft'] }};
        {{ \App\Filament\Support\RoleTheme::primaryCssVariables() }}
        --tb-bg: #FFFFFE;        /* the page and the sidebar are one plain sheet */
        --tb-card: #FFFFFE;
        --tb-ink: #0B1F4B;       /* headings, figures, the ledger rule */
        --tb-text: #26324D;      /* body */
        --tb-muted: #555F75;
        --tb-line: #E3E3DE;
        --tb-line-2: #EEEEEA;
        --tb-hover: #F9F9F7;
        --tb-radius: 8px;
        /* Teal = "money is safe" (the app's meaning). Only on the held part of the money path and verified users. */
        --tb-teal: #0E9F9A;      /* lines and dots (3.3:1 on white, enough for graphics) */
        --tb-teal-text: #0B7C78; /* text (5:1 on white) */
        --tb-teal-soft: #E8F5F3;
        --tb-amber: #B45309;
        --tb-red: #B91C1C;
        --tb-mono: "IBM Plex Mono", ui-monospace, monospace;
    }
    .dark {
        --tb-bg: #11161F;
        --tb-card: #11161F;
        --tb-ink: #E8ECF3;
        --tb-text: #CDD3DE;
        --tb-muted: #98A2B3;
        --tb-line: #2A3140;
        --tb-line-2: #222836;
        --tb-hover: #1A202B;
        --tb-soft: var(--tb-dark-soft);
        --tb-navy-2: #1A2A4F;
        --tb-teal: #2DD4BF;
        --tb-teal-text: #5EEAD4;
        --tb-teal-soft: #0F2E2D;
        --tb-amber: #FBBF24;
        --tb-red: #F87171;
    }

    /* ---------- Page ---------- */
    .fi-body, .fi-layout, .fi-main-ctn { background: var(--tb-bg) !important; }
    .fi-header-heading { font-weight: 600 !important; letter-spacing: -.02em; color: var(--tb-ink) !important; }
    .fi-breadcrumbs-item-label { font-size: .8rem; color: var(--tb-muted) !important; }
    .fi-section-header-heading, .fi-ta-header-heading { color: var(--tb-ink) !important; font-weight: 600 !important; }

    /* ---------- Top bar: navy, the one dark surface (same navy as the website's closing band) ---------- */
    .fi-topbar, .fi-topbar-ctn .fi-topbar { background: var(--tb-navy) !important; border-bottom: 0 !important; box-shadow: none !important; --tw-ring-shadow: 0 0 #0000 !important; }
    .fi-topbar .fi-icon-btn, .fi-topbar .fi-icon-btn svg, .fi-topbar-item-btn, .fi-topbar-item-label { color: var(--tb-on-navy) !important; }
    .fi-topbar .fi-icon-btn:hover { background: var(--tb-navy-2) !important; }
    .fi-topbar .fi-icon-btn:focus-visible { outline: 2px solid var(--tb-on-navy); outline-offset: 2px; }
    /* search on navy: a darker field with light text */
    .fi-topbar .fi-global-search-field .fi-input-wrp {
        background: var(--tb-navy-2) !important; --tw-ring-color: transparent !important; box-shadow: inset 0 0 0 1px #2A3E6E !important;
    }
    .fi-topbar .fi-global-search-field input { color: var(--tb-on-navy) !important; }
    .fi-topbar .fi-global-search-field input::placeholder { color: var(--tb-on-navy-muted) !important; }
    .fi-topbar .fi-global-search-field svg { color: var(--tb-on-navy-muted) !important; }
    .fi-topbar .fi-global-search-field .fi-input-wrp:focus-within { box-shadow: inset 0 0 0 2px var(--tb-on-navy) !important; }
    .fi-topbar .fi-user-avatar, .fi-topbar .fi-avatar { box-shadow: 0 0 0 1px #2A3E6E; }

    /* ---------- Logo (filament/brand.blade.php + partials/wordmark-mark) ---------- */
    .tb-brand { display: flex; align-items: center; gap: .6rem; }
    .wordmark-mark { display: inline-grid; place-items: center; width: 30px; height: 30px; border-radius: 7px; flex: none; background: var(--tb-navy); color: var(--tb-on-navy); }
    .wordmark-mark svg { width: 18px; height: 18px; }
    .tb-brand-name { font-weight: 600; font-size: 1.05rem; letter-spacing: -.01em; color: var(--tb-ink); }
    /* inside the navy top bar the tile turns white with a navy shield */
    .fi-topbar .wordmark-mark { background: var(--tb-on-navy); color: var(--tb-navy); }
    .fi-topbar .tb-brand-name { color: var(--tb-on-navy); }
    /* which staff account is logged in: the role colour as a small tag */
    .tb-brand-tag {
        font-size: .75rem; font-weight: 600; padding: .1rem .45rem; border-radius: 4px;
        color: var(--tb-accent); background: var(--tb-soft);
    }
    .dark .tb-brand-tag { color: #fff; }

    /* ---------- Sidebar: grouped menu, current page = bold + accent bar ---------- */
    .fi-sidebar { background: var(--tb-card) !important; border-right: 1px solid var(--tb-line); }
    .fi-sidebar-group-label { font-size: .75rem !important; font-weight: 500 !important; color: var(--tb-muted) !important; }
    .fi-sidebar-item-btn { border-radius: 6px !important; position: relative; }
    .fi-sidebar-item-label { color: var(--tb-text) !important; }
    .fi-sidebar-item-btn:hover { background: var(--tb-hover) !important; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--tb-soft) !important; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn::before {
        content: ""; position: absolute; left: -.5rem; top: 6px; bottom: 6px; width: 3px; border-radius: 0 2px 2px 0; background: var(--tb-accent);
    }
    .fi-sidebar-item.fi-active .fi-sidebar-item-label { font-weight: 600; color: var(--tb-accent) !important; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn svg { color: var(--tb-accent) !important; }
    .dark .fi-sidebar-item.fi-active .fi-sidebar-item-label,
    .dark .fi-sidebar-item.fi-active > .fi-sidebar-item-btn svg { color: #fff !important; }

    /* Collapsed menu = icon rail (sidebarCollapsibleOnDesktop): 44x44 tiles, current page = solid accent tile */
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-btn {
        position: relative; justify-content: center;
        width: 44px; height: 44px; margin: 0 auto; padding: 0 !important;
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn::before { display: none; }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--tb-accent) !important; }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn svg { color: #fff !important; }
    /* groups in the rail: a hairline between them instead of the label */
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-group + .fi-sidebar-group { border-top: 1px solid var(--tb-line); padding-top: .5rem; }
    /* counts sit on the tile's top-right corner */
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn {
        display: flex !important; position: absolute; top: -5px; right: -7px; pointer-events: none;
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge {
        min-width: 18px; height: 18px; padding: 0 5px; justify-content: center; border-radius: 4px;
        font-size: 10px; font-weight: 700; line-height: 18px;
        color: #fff !important; background: #334155 !important;
        box-shadow: 0 0 0 2px var(--tb-card) !important;
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge.fi-color-danger { background: #B91C1C !important; }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge.fi-color-warning { background: #B45309 !important; }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge * { color: #fff !important; }

    /* ---------- Sections, tables, charts: no cards. Heading on a 2px navy rule, content on hairlines ---------- */
    .fi-section:not(.fi-section-not-contained), .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-sc-tabs.fi-contained, .fi-wi-chart .fi-section {
        background: transparent !important;
        border: 0 !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        --tw-ring-shadow: 0 0 #0000 !important;
    }
    .fi-section:not(.fi-section-not-contained) > .fi-section-header {
        padding: 0 0 .6rem !important; border-bottom: 2px solid var(--tb-ink);
    }
    .fi-section:not(.fi-section-not-contained) > .fi-section-content-ctn > .fi-section-content { padding: 1rem 0 1.25rem !important; }
    .fi-section:not(.fi-section-not-contained) > .fi-section-content-ctn { border: 0 !important; }
    .fi-section-header-description { color: var(--tb-muted) !important; }
    /* a section inside a section or a tab: a 1px rule, so the levels stay apart without boxes */
    .fi-sc-tabs .fi-section:not(.fi-section-not-contained) > .fi-section-header,
    .fi-section .fi-section:not(.fi-section-not-contained) > .fi-section-header { border-bottom-width: 1px; border-bottom-color: var(--tb-line); }
    .fi-section-header-heading { font-size: 1.05rem !important; }
    /* sections in a column: space between them, not boxes */
    .fi-sc > .fi-grid-col + .fi-grid-col > .fi-sc-component > .fi-section { margin-top: .5rem; }

    /* tables sit on the page: no frame around the toolbar, rows or pagination */
    .fi-ta-ctn { overflow: visible; }
    .fi-ta-header-toolbar { padding-inline: 0 !important; }
    .fi-ta-content { border: 0 !important; }
    .fi-ta-header-cell:first-child, .fi-ta-row > .fi-ta-cell:first-child { padding-left: 0 !important; }
    .fi-ta-row > .fi-ta-cell:first-child .fi-ta-text { padding-left: 0 !important; } /* first column lines up with its heading */
    .fi-ta-table > thead > tr { background: transparent !important; }
    .fi-ta-footer, .fi-pagination { padding-inline: 0 !important; }
    .fi-ta-ctn > .fi-ta-footer, .fi-ta-ctn .fi-ta-footer { border-top: 1px solid var(--tb-line) !important; }
    /* the small table inside a detail page (status history and others) */
    .fi-in-table-repeatable, .fi-in-table-repeatable > table {
        border: 0 !important; border-radius: 0 !important; box-shadow: none !important; --tw-ring-shadow: 0 0 #0000 !important; background: transparent !important;
    }
    .fi-in-table-repeatable > table > thead > tr > th { background: transparent !important; border-bottom: 1px solid var(--tb-ink) !important; padding-left: 0 !important; }
    .fi-in-table-repeatable > table > tbody > tr > td { padding-left: 0 !important; border-color: var(--tb-line-2) !important; }

    /* charts: the canvas sits under the heading, no frame */
    .fi-wi-chart .fi-section > .fi-section-content-ctn > .fi-section-content { padding-inline: 0 !important; }

    /* ---------- Tabs: a plain underline row, current tab = ink text + 2px accent underline ---------- */
    .fi-sc-tabs:not(.fi-contained) > .fi-tabs, .fi-tabs:not(.fi-contained .fi-tabs) {
        background: transparent !important; border: 0 !important; border-bottom: 1px solid var(--tb-line) !important;
        border-radius: 0 !important; box-shadow: none !important; --tw-ring-shadow: 0 0 #0000 !important;
        padding: 0 !important; gap: .25rem !important; margin-inline: 0 !important; max-width: none !important; justify-content: flex-start !important;
    }
    .fi-tabs-item { border-radius: 0 !important; background: transparent !important; padding: .7rem .6rem !important; margin-bottom: -1px; border-bottom: 2px solid transparent; }
    .fi-tabs-item:hover .fi-tabs-item-label { color: var(--tb-ink) !important; }
    .fi-tabs-item.fi-active { border-bottom-color: var(--tb-accent); }
    .fi-tabs-item.fi-active .fi-tabs-item-label { color: var(--tb-ink) !important; font-weight: 600; }
    .fi-tabs-item .fi-badge { border-radius: 4px !important; }
    /* tabs inside a card (detail pages) keep the card, with the same underline treatment */
    .fi-sc-tabs.fi-contained > .fi-tabs { border-bottom: 1px solid var(--tb-line) !important; padding-inline: 0 !important; margin-inline: 0 !important; }
    .fi-sc-tabs.fi-contained > .fi-sc-tabs-tab { padding: 1.5rem 0 0 !important; }

    /* ---------- Tables: a ledger. 2px navy rule on top, hairline rows ---------- */
    .fi-ta-header-toolbar { border-bottom: 2px solid var(--tb-ink) !important; }
    .fi-ta-header-cell { background: transparent !important; border-bottom: 1px solid var(--tb-line) !important; }
    .fi-ta-header-cell, .fi-ta-header-cell * { font-size: .8rem !important; font-weight: 500 !important; color: var(--tb-muted) !important; }
    .fi-ta-row { border-color: var(--tb-line-2) !important; }
    .fi-ta-row:hover { background: var(--tb-hover) !important; }
    .fi-ta-text-item-label { font-variant-numeric: tabular-nums; }

    /* ---------- Badges: flat labels, 4px corners, no ring ---------- */
    .fi-badge { border-radius: 4px !important; --tw-ring-shadow: 0 0 #0000 !important; box-shadow: none !important; font-weight: 600 !important; }
    .fi-badge-label::first-letter { text-transform: uppercase; } /* "open" -> "Open" */

    /* ---------- Buttons: 8px, no shadow, primary = role colour ---------- */
    .fi-btn { border-radius: var(--tb-radius) !important; box-shadow: none !important; font-weight: 600 !important; }
    .fi-btn:focus-visible { outline: 2px solid var(--tb-accent); outline-offset: 2px; }
    /* Filament picks the button shade by contrast and lands on a pale one for navy: set the filled primary button by hand (light mode) */
    html:not(.dark) .fi-btn.fi-color-primary:not(.fi-outlined):not(.fi-link) { background: var(--tb-accent) !important; color: #fff !important; }
    html:not(.dark) .fi-btn.fi-color-primary:not(.fi-outlined):not(.fi-link):hover { background: var(--primary-700) !important; }
    html:not(.dark) .fi-btn.fi-color-primary:not(.fi-outlined):not(.fi-link) svg { color: #fff !important; }
    .fi-input-wrp { border-radius: var(--tb-radius) !important; }
    /* plain (grey) buttons on the white page: a hairline so they still read as buttons */
    .fi-btn:not(.fi-color) { border: 1px solid var(--tb-line) !important; background: var(--tb-card); }
    .fi-btn:not(.fi-color):hover { background: var(--tb-hover) !important; border-color: var(--tb-muted) !important; }

    /* ---------- Sign-in page: navy panel left (filament/login-aside.blade.php), form right ---------- */
    .fi-simple-layout:has(.tb-login-aside) {
        display: grid !important; grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); min-height: 100vh; background: var(--tb-bg) !important;
    }
    .tb-login-aside {
        align-self: stretch; min-height: 100vh; display: flex; flex-direction: column; justify-content: space-between; gap: 2rem;
        padding: 3rem; background: var(--tb-navy); color: var(--tb-on-navy);
    }
    .tb-login-brand { display: flex; align-items: center; gap: .6rem; font-weight: 600; font-size: 1.15rem; letter-spacing: -.01em; }
    .tb-login-aside .wordmark-mark { background: var(--tb-on-navy); color: var(--tb-navy); }
    .tb-login-title { font-size: clamp(2rem, 3vw, 2.75rem); font-weight: 600; letter-spacing: -.022em; line-height: 1.05; }
    .tb-login-text { margin-top: 1rem; max-width: 36ch; font-size: 1.05rem; line-height: 1.5; color: var(--tb-on-navy-muted); }
    .tb-login-foot { font-size: .85rem; color: var(--tb-on-navy-muted); border-top: 1px solid #2A3E6E; padding-top: 1rem; }
    .fi-simple-layout:has(.tb-login-aside) .fi-simple-main-ctn { align-self: stretch; display: grid; place-items: center; padding: 2rem; background: var(--tb-card); }
    .fi-simple-main { border: 1px solid var(--tb-line); border-radius: 10px !important; box-shadow: none !important; --tw-ring-shadow: 0 0 #0000 !important; background: var(--tb-card) !important; }
    .fi-simple-layout:has(.tb-login-aside) .fi-simple-main { border: 0; background: transparent !important; width: 100%; max-width: 26rem; }
    /* the aside already shows the logo: hide the repeat above the form, left-align the heading */
    .fi-simple-layout:has(.tb-login-aside) .fi-simple-header .fi-logo,
    .fi-simple-layout:has(.tb-login-aside) .fi-simple-header .tb-brand { display: none; }
    .fi-simple-layout:has(.tb-login-aside) .fi-simple-header { align-items: flex-start; text-align: left; }
    .fi-simple-header-heading { font-weight: 600 !important; letter-spacing: -.02em; color: var(--tb-ink) !important; }
    @media (max-width: 900px) {
        .fi-simple-layout:has(.tb-login-aside) { grid-template-columns: minmax(0, 1fr); grid-template-rows: auto 1fr; }
        .tb-login-aside { min-height: 0; padding: 1.25rem 1.5rem; flex-direction: row; align-items: center; }
        .tb-login-copy, .tb-login-foot { display: none; }
    }

    /* ---------- Page header: title, then the App\Filament\Support\Hero line (pills + numbers) ---------- */
    .fi-header { flex-wrap: wrap; align-items: flex-start; gap: 1rem; }
    .fi-header > div:first-child { flex: 1 1 auto; width: 100%; min-width: 0; }
    .fi-header .fi-header-subheading { color: var(--tb-muted) !important; margin-top: .35rem; max-width: none !important; }
    /* Wide screens: header buttons top-right, so the numbers row below the title can use the full width */
    @media (min-width: 1100px) {
        .fi-page:not(.tb-dashboard) .fi-header { position: relative; }
        .fi-page:not(.tb-dashboard) .fi-header .fi-header-actions-ctn { position: absolute; top: 0; right: 0; }
        .fi-header:has(.fi-header-actions-ctn) .fi-breadcrumbs,
        .fi-header:has(.fi-header-actions-ctn) .fi-header-heading,
        .fi-header:has(.fi-header-actions-ctn) .tb-ph { max-width: calc(100% - 400px); }
    }

    .tb-ph { display: flex; align-items: center; gap: .85rem; }
    .tb-ph-avatar {
        width: 3rem; height: 3rem; border-radius: 999px; flex: none; overflow: hidden;
        display: grid; place-items: center; font-size: 1.1rem; font-weight: 600;
        background: var(--tb-soft); color: var(--tb-accent); border: 1px solid var(--tb-line);
    }
    .dark .tb-ph-avatar { color: #fff; }
    .tb-ph-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .tb-ph-body { display: flex; flex-direction: column; gap: .45rem; min-width: 0; }
    .tb-ph-text { font-size: .95rem; color: var(--tb-muted); }
    .tb-ph-pills { display: flex; flex-wrap: wrap; gap: .35rem; }
    .tb-ph-pill { padding: .15rem .5rem; border-radius: 4px; font-size: .78rem; font-weight: 600; border: 1px solid transparent; }
    /* status words keep their meaning colours; "white" / "gray" = plain label */
    .tb-ph-pill-white, .tb-ph-pill-gray { background: var(--tb-card); color: var(--tb-text); border-color: var(--tb-line); }
    .tb-ph-pill-green { background: #DCF5E3; color: #166534; }
    .tb-ph-pill-amber { background: #FDEBD3; color: #92400E; }
    .tb-ph-pill-red { background: #FDE2E2; color: #991B1B; }
    .tb-ph-pill-blue { background: #E4E9F4; color: #1B3570; }
    .dark .tb-ph-pill-green { background: #14532D; color: #DCF5E3; }
    .dark .tb-ph-pill-amber { background: #78350F; color: #FDEBD3; }
    .dark .tb-ph-pill-red { background: #7F1D1D; color: #FDE2E2; }
    .dark .tb-ph-pill-blue { background: #1E3463; color: #E4E9F4; }

    /* numbers row: a ruled strip (2px navy rule, hairline dividers), value large on top, no box */
    .tb-ph-stats {
        display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); margin-top: 1.25rem;
        border-top: 2px solid var(--tb-ink); border-bottom: 1px solid var(--tb-line);
    }
    .tb-hero-stat {
        display: flex; flex-direction: column; gap: .15rem; padding: .85rem 1.25rem .9rem 0; min-width: 0;
    }
    .tb-hero-stat + .tb-hero-stat { padding-left: 1.25rem; border-left: 1px solid var(--tb-line); }
    .tb-hero-stat-value { font-size: 1.35rem; font-weight: 600; letter-spacing: -.01em; color: var(--tb-ink); font-variant-numeric: tabular-nums; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .tb-hero-stat-label { font-size: .8rem; color: var(--tb-muted); }

    /* ---------- Detail pages ---------- */
    .fi-in-entry-label { color: var(--tb-muted) !important; font-size: .8rem !important; font-weight: 500 !important; }

    @media (max-width: 600px) {
        .tb-ph-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .tb-hero-stat, .tb-hero-stat + .tb-hero-stat { padding: .65rem .75rem .7rem 0; border-left: 0; }
        .tb-hero-stat:nth-child(even) { padding-left: .75rem; border-left: 1px solid var(--tb-line); }
        .tb-hero-stat:nth-child(n+3) { border-top: 1px solid var(--tb-line); }
        .tb-hero-stat-value { font-size: 1.05rem; } /* "RM8,300.00" fits on a phone */
    }

    /* ---------- Dashboard layout (wide screens) ----------
       Two columns that stack on their own: left = work queue, then the weekly chart; right = money path, then the outcomes chart.
       Without this, each grid row is as tall as the money path and a short queue leaves a gap. Order = widget $sort (0..3). */
    @media (min-width: 1280px) {
        .tb-dashboard .fi-grid:has(.tb-path) { align-items: start; }
        .tb-dashboard .fi-grid:has(.tb-path) > :nth-child(1), .tb-dashboard .fi-grid:has(.tb-path) > :nth-child(1) > .fi-wi-widget { grid-column: 1 / span 2; grid-row: 1; }
        .tb-dashboard .fi-grid:has(.tb-path) > :nth-child(2), .tb-dashboard .fi-grid:has(.tb-path) > :nth-child(2) > .fi-wi-widget { grid-column: 3; grid-row: 1 / span 2; }
        .tb-dashboard .fi-grid:has(.tb-path) > :nth-child(3), .tb-dashboard .fi-grid:has(.tb-path) > :nth-child(3) > .fi-wi-widget { grid-column: 1 / span 2; grid-row: 2 / span 2; }
        .tb-dashboard .fi-grid:has(.tb-path) > :nth-child(4), .tb-dashboard .fi-grid:has(.tb-path) > :nth-child(4) > .fi-wi-widget { grid-column: 3; grid-row: 3; }
    }

    /* ---------- Dashboard panels (NeedsAction, MoneyPath) ---------- */
    /* no card: the panel is its heading on a 2px navy rule, like every section */
    .tb-panel { background: transparent; }
    .tb-panel-head { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; flex-wrap: wrap; border-bottom: 2px solid var(--tb-ink); }
    .tb-panel > .tb-panel-title { border-bottom: 2px solid var(--tb-ink); }
    .tb-panel-title { font-size: 1.05rem; font-weight: 600; letter-spacing: -.01em; color: var(--tb-ink); padding: 0 0 .6rem; }
    .tb-panel-head .tb-panel-title { padding-right: 0; }
    .tb-panel-meta { font-size: .85rem; color: var(--tb-muted); }

    /* Work queue: count | what | oldest wait | action */
    .tb-queue-row {
        display: grid; grid-template-columns: 3rem minmax(0, 1fr) 9rem auto; align-items: center; gap: 1rem;
        padding: 1rem 0; color: var(--tb-text); text-decoration: none; position: relative;
    }
    .tb-queue-row + .tb-queue-row::before { content: ""; position: absolute; top: 0; left: 0; right: 0; border-top: 1px solid var(--tb-line); }
    .tb-queue-row:hover { background: var(--tb-hover); }
    .tb-queue-row:focus-visible { outline: 2px solid var(--tb-accent); outline-offset: -2px; }
    .tb-queue-count { font-size: 1.6rem; font-weight: 600; letter-spacing: -.02em; color: var(--tb-ink); font-variant-numeric: tabular-nums; line-height: 1; }
    .tb-queue-text { display: flex; flex-direction: column; gap: .1rem; min-width: 0; }
    .tb-queue-title { font-weight: 600; color: var(--tb-ink); }
    .tb-queue-sub { font-size: .875rem; color: var(--tb-muted); }
    .tb-queue-wait { display: flex; flex-direction: column; font-size: .875rem; font-weight: 600; color: var(--tb-ink); font-variant-numeric: tabular-nums; }
    .tb-queue-wait-label { font-size: .75rem; font-weight: 400; color: var(--tb-muted); }
    /* Outlined button on every row; only the top row (longest wait = do this next) gets the filled one */
    .tb-queue-go {
        min-width: 5.5rem; text-align: center; /* same width on every row, so the columns line up */
        font-size: .875rem; font-weight: 600; padding: .5rem .9rem; border-radius: var(--tb-radius);
        border: 1px solid var(--tb-line); color: var(--tb-ink); background: var(--tb-card);
        transition: background-color 120ms ease-out, border-color 120ms ease-out;
    }
    .tb-queue-row:hover .tb-queue-go { border-color: var(--tb-muted); }
    .tb-queue-row:active .tb-queue-go { background: var(--tb-hover); }
    .tb-queue-row.is-next .tb-queue-go { background: var(--primary-600); border-color: var(--primary-600); color: #fff; }
    .tb-queue-row.is-next:hover .tb-queue-go { background: var(--primary-700); border-color: var(--primary-700); }
    .tb-queue-row.is-next .tb-queue-count { font-size: 2rem; }
    .tb-queue-empty { padding: 1.25rem 0 1.5rem; }
    .tb-queue-empty .tb-queue-sub { margin-top: .25rem; }
    @media (max-width: 640px) {
        .tb-queue-row { grid-template-columns: 2.5rem minmax(0, 1fr) auto; row-gap: .4rem; }
        .tb-queue-wait { grid-column: 2; grid-row: 2; flex-direction: row; gap: .3rem; }
        .tb-queue-go { grid-column: 3; grid-row: 1 / span 2; }
    }

    /* ---------- Amounts: small "RM", tabular figures (filament/partials/money.blade.php) ---------- */
    .tb-money { font-variant-numeric: tabular-nums; font-weight: 600; white-space: nowrap; color: var(--tb-ink); }
    .tb-money-cur { font-size: .72em; font-weight: 500; color: var(--tb-muted); margin-right: .15em; }

    /* ---------- Money path (MoneyPath): a vertical track like the app's deal step tracker ----------
       One grey line runs through every stage dot; the "Held by Stripe" part is drawn in teal on top of it. */
    .tb-path { position: relative; padding: .5rem 0 .75rem; }
    .tb-path::before {
        content: ""; position: absolute; left: calc(.75rem + 5px - 1px); top: 1.35rem; bottom: 1.6rem;
        width: 2px; background: var(--tb-line);
    }
    .tb-path-aside::before { display: none; } /* the "sent back" stages are off the path: no line */
    .tb-stage-link, .tb-path-group-head {
        position: relative; display: grid; grid-template-columns: 10px minmax(0, 1fr) auto; align-items: center; gap: .85rem;
        padding: .6rem .75rem; color: var(--tb-text); text-decoration: none;
    }
    .tb-stage-link:hover, .tb-path-group-head:hover { background: var(--tb-hover); }
    .tb-stage-link:focus-visible, .tb-path-group-head:focus-visible { outline: 2px solid var(--tb-accent); outline-offset: -2px; }

    .tb-stage-dot {
        position: relative; z-index: 1; width: 10px; height: 10px; border-radius: 999px;
        background: var(--tb-card); border: 2px solid var(--tb-muted);
    }
    .tb-stage-label { display: flex; flex-direction: column; font-size: .9rem; min-width: 0; color: var(--tb-ink); }
    .tb-stage-note { font-size: .75rem; color: var(--tb-muted); }
    .tb-stage-figures { display: flex; flex-direction: column; align-items: flex-end; gap: .05rem; }
    .tb-stage-count { font-size: .75rem; color: var(--tb-muted); font-variant-numeric: tabular-nums; }
    .tb-stage-figures .tb-money { font-size: .95rem; }
    .tb-path-aside .tb-stage-figures, .tb-path:not(:has(.tb-money)) .tb-stage-figures { flex-direction: row; align-items: baseline; gap: .5rem; }
    .tb-path:not(:has(.tb-money)) .tb-stage-count { font-size: .95rem; font-weight: 600; color: var(--tb-ink); }
    .tb-stage.is-empty .tb-stage-label, .tb-stage.is-empty .tb-money { color: var(--tb-muted); }

    /* stage colours = real states only */
    .tb-stage-held .tb-stage-dot { background: var(--tb-teal); border-color: var(--tb-teal); }
    .tb-stage-problem .tb-stage-dot { background: var(--tb-red); border-color: var(--tb-red); }
    .tb-stage-action .tb-stage-dot { background: var(--tb-amber); border-color: var(--tb-amber); }
    .tb-stage-done .tb-stage-dot { background: var(--tb-navy); border-color: var(--tb-navy); }
    .dark .tb-stage-done .tb-stage-dot { background: var(--tb-ink); border-color: var(--tb-ink); }
    .tb-stage-stopped .tb-stage-dot { border-style: dashed; }
    .tb-stage.is-empty .tb-stage-dot { background: var(--tb-card); border-color: var(--tb-muted); }

    /* the held group: teal line segment + tinted band, the one place teal is a fill */
    .tb-path-group { position: relative; background: var(--tb-teal-soft); margin: .25rem 0; }
    .tb-path-group::before {
        content: ""; position: absolute; left: calc(.75rem + 5px - 1px); top: 1.1rem; bottom: 1.1rem;
        width: 2px; background: var(--tb-teal); z-index: 1;
    }
    .tb-path-group-head { font-weight: 600; color: var(--tb-teal-text); }
    .tb-path-group-head .tb-stage-dot { width: 10px; height: 10px; background: var(--tb-teal); border-color: var(--tb-teal); }
    .tb-path-group-head .tb-money { color: var(--tb-teal-text); font-size: 1.2rem; font-weight: 600; }
    .tb-path-group-head .tb-money-cur { color: var(--tb-teal-text); }
    .tb-path-group .tb-stage-link:hover, .tb-path-group-head:hover { background: color-mix(in srgb, var(--tb-teal) 12%, var(--tb-card)); }

    .tb-path-aside-title { font-size: .8rem; font-weight: 500; color: var(--tb-muted); padding: .75rem 0 0; margin: .5rem 0 0; border-top: 1px solid var(--tb-line); }

    @media (prefers-reduced-motion: reduce) { .tb-queue-go { transition: none; } }
</style>
