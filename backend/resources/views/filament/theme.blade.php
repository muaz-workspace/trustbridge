{{--
    TrustBridge admin theme. Plain CSS added to every admin page by AdminPanelProvider (renderHook HEAD_END), no npm build.

    Rules (so the panel reads as a work tool, not a template):
      - Flat surfaces: white cards with a thin border on a light grey page. No gradients, no glow.
      - Shadow only on things that float above the page (modals, dropdowns): Filament's own.
      - Three corner sizes: 6px (pills, small controls), 8px (buttons, inputs: Filament default), 10px (cards).
      - One accent colour per staff role (RoleTheme: Super = blue, Reviewer = violet, Finance = green),
        used for buttons, links and the current menu item. Navy #0B1F4B (the app's brand colour) is the logo.
      - Teal means "money is safe" (same as the app): only on the "Held by Stripe" part of the dashboard money path.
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
        --tb-accent: {{ $tbRole['accent'] }};
        --tb-soft: {{ $tbRole['soft'] }};
        --tb-dark-soft: {{ $tbRole['dark_soft'] }};
        {{ \App\Filament\Support\RoleTheme::primaryCssVariables() }}
        --tb-bg: #F4F5F7;
        --tb-card: #FFFFFF;
        --tb-text: #0F172A;
        --tb-muted: #5B6478;
        --tb-line: #E2E5EB;
        --tb-hover: #F7F8FA;
        --tb-radius: 10px;
        /* Teal = "money is safe" (the app's meaning). Only on the held part of the money path and verified users. */
        --tb-teal: #0E9F9A;      /* lines and dots (3.3:1 on white, enough for graphics) */
        --tb-teal-text: #0B7C78; /* text (5:1 on white) */
        --tb-teal-soft: #E6F6F5;
        --tb-amber: #B45309;
        --tb-red: #B91C1C;
    }
    .dark {
        --tb-bg: #0D1117;
        --tb-card: #161B24;
        --tb-text: #E5E9F0;
        --tb-muted: #98A2B3;
        --tb-line: #2A3140;
        --tb-hover: #1C2230;
        --tb-soft: var(--tb-dark-soft);
        --tb-teal: #2DD4BF;
        --tb-teal-text: #5EEAD4;
        --tb-teal-soft: #0F2E2D;
        --tb-amber: #FBBF24;
        --tb-red: #F87171;
    }

    /* ---------- Page ---------- */
    .fi-body, .fi-layout, .fi-main-ctn { background: var(--tb-bg) !important; }
    .fi-header-heading { font-weight: 700; letter-spacing: -.01em; }

    /* ---------- Top bar: plain, separated from the page by a line ---------- */
    .fi-topbar { background: var(--tb-card) !important; border-bottom: 1px solid var(--tb-line) !important; box-shadow: none !important; }

    /* ---------- Logo (filament/brand.blade.php) ---------- */
    .tb-brand { display: flex; align-items: center; gap: .55rem; }
    .tb-brand-mark {
        width: 2rem; height: 2rem; border-radius: 8px; flex: none;
        display: grid; place-items: center; background: var(--tb-navy);
    }
    .tb-brand-mark svg { width: 1.15rem; height: 1.15rem; color: #fff; }
    .tb-brand-name { font-weight: 700; font-size: 1.05rem; color: var(--tb-navy); }
    .dark .tb-brand-mark { background: #1E3A8A; }
    .dark .tb-brand-name { color: var(--tb-text); }
    /* which staff account is logged in: the one place the role colour is a fill */
    .tb-brand-tag {
        font-size: .75rem; font-weight: 600; padding: .1rem .45rem; border-radius: 6px;
        color: var(--tb-accent); background: var(--tb-soft);
    }
    .dark .tb-brand-tag { color: #fff; }

    /* ---------- Sidebar ---------- */
    .fi-sidebar { background: var(--tb-card) !important; border-right: 1px solid var(--tb-line); }
    .fi-sidebar-item-btn { border-radius: 8px !important; }
    /* current page: accent text + weight + tint, so it is not marked by colour alone */
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--tb-soft) !important; }
    .fi-sidebar-item.fi-active .fi-sidebar-item-label { font-weight: 700; color: var(--tb-accent) !important; }
    .fi-sidebar-item.fi-active > .fi-sidebar-item-btn svg { color: var(--tb-accent) !important; }
    .dark .fi-sidebar-item.fi-active .fi-sidebar-item-label,
    .dark .fi-sidebar-item.fi-active > .fi-sidebar-item-btn svg { color: #fff !important; }

    /* Collapsed menu = icon rail (sidebarCollapsibleOnDesktop): 44x44 tiles, current page = solid accent tile */
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-btn {
        position: relative; justify-content: center;
        width: 44px; height: 44px; margin: 0 auto; padding: 0 !important;
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn { background: var(--tb-accent) !important; }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item.fi-active > .fi-sidebar-item-btn svg { color: #fff !important; }
    /* counts sit on the tile's top-right corner */
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn {
        display: flex !important; position: absolute; top: -5px; right: -7px; pointer-events: none;
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge {
        min-width: 18px; height: 18px; padding: 0 5px; justify-content: center; border-radius: 6px;
        font-size: 10px; font-weight: 700; line-height: 18px;
        color: #fff !important; background: #334155 !important;
        box-shadow: 0 0 0 2px var(--tb-card) !important;
    }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge.fi-color-danger { background: #B91C1C !important; }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge.fi-color-warning { background: #B45309 !important; }
    .fi-sidebar:not(.fi-sidebar-open) .fi-sidebar-item-badge-ctn .fi-badge * { color: #fff !important; }

    /* ---------- Cards: sections, tables, charts, tabs ---------- */
    .fi-section:not(.fi-section-not-contained), .fi-ta-ctn, .fi-wi-stats-overview-stat, .fi-sc-tabs.fi-contained, .fi-wi-chart .fi-section,
    .fi-sc-tabs:not(.fi-contained) > .fi-tabs /* list page tabs (Transactions): one flat bar, not a box in a box */ {
        background: var(--tb-card) !important;
        border-radius: var(--tb-radius) !important;
        border: 1px solid var(--tb-line) !important;
        box-shadow: none !important;
        --tw-ring-shadow: 0 0 #0000 !important;
    }
    .fi-ta-ctn { overflow: hidden; }
    .fi-section-header-heading { font-weight: 600; }
    /* cards inside cards (sections inside tabs) keep the line, lose nothing else */
    .fi-sc-tabs .fi-section:not(.fi-section-not-contained),
    .fi-section .fi-section:not(.fi-section-not-contained) { border-radius: 8px !important; }

    /* ---------- Login ---------- */
    .fi-simple-layout { background: var(--tb-bg) !important; min-height: 100vh; }
    .fi-simple-main { border: 1px solid var(--tb-line); border-radius: 12px !important; box-shadow: none !important; --tw-ring-shadow: 0 0 #0000 !important; }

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
        display: grid; place-items: center; font-size: 1.1rem; font-weight: 700;
        background: var(--tb-soft); color: var(--tb-accent); border: 1px solid var(--tb-line);
    }
    .dark .tb-ph-avatar { color: #fff; }
    .tb-ph-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .tb-ph-body { display: flex; flex-direction: column; gap: .45rem; min-width: 0; }
    .tb-ph-text { font-size: .95rem; color: var(--tb-muted); }
    .tb-ph-pills { display: flex; flex-wrap: wrap; gap: .35rem; }
    .tb-ph-pill { padding: .15rem .5rem; border-radius: 6px; font-size: .78rem; font-weight: 600; border: 1px solid transparent; }
    /* status words keep their meaning colours; "white" / "gray" = plain label */
    .tb-ph-pill-white, .tb-ph-pill-gray { background: var(--tb-card); color: var(--tb-text); border-color: var(--tb-line); }
    .tb-ph-pill-green { background: #DCF5E3; color: #166534; }
    .tb-ph-pill-amber { background: #FDEBD3; color: #92400E; }
    .tb-ph-pill-red { background: #FDE2E2; color: #991B1B; }
    .tb-ph-pill-blue { background: #DCE6FF; color: #1E40AF; }
    .dark .tb-ph-pill-green { background: #14532D; color: #DCF5E3; }
    .dark .tb-ph-pill-amber { background: #78350F; color: #FDEBD3; }
    .dark .tb-ph-pill-red { background: #7F1D1D; color: #FDE2E2; }
    .dark .tb-ph-pill-blue { background: #1E3A8A; color: #DCE6FF; }

    /* numbers row: one bordered strip split into cells, value on top */
    .tb-ph-stats {
        display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); margin-top: 1rem;
        background: var(--tb-card); border: 1px solid var(--tb-line); border-radius: var(--tb-radius); overflow: hidden;
    }
    .tb-hero-stat {
        display: flex; flex-direction: column; gap: .1rem; padding: .75rem 1rem; min-width: 0;
        box-shadow: -1px 0 0 var(--tb-line), 0 -1px 0 var(--tb-line); /* inner dividers that survive wrapping */
    }
    .tb-hero-stat-value { font-size: 1.15rem; font-weight: 700; color: var(--tb-text); font-variant-numeric: tabular-nums; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .tb-hero-stat-label { font-size: .8rem; color: var(--tb-muted); }

    /* ---------- Tables ---------- */
    .fi-ta-header-cell { background: var(--tb-hover); }
    .fi-ta-header-cell, .fi-ta-header-cell * { font-size: .8rem !important; font-weight: 600 !important; color: var(--tb-muted) !important; }
    .fi-ta-row:hover { background: var(--tb-hover) !important; }

    /* ---------- Detail pages ---------- */
    .fi-in-entry-label { color: var(--tb-muted) !important; font-size: .8rem !important; }

    @media (max-width: 600px) {
        .tb-ph-stats { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .tb-hero-stat { padding: .6rem .75rem; }
        .tb-hero-stat-value { font-size: 1rem; } /* "RM8,300.00" fits on a phone */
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
    .tb-panel { background: var(--tb-card); border: 1px solid var(--tb-line); border-radius: var(--tb-radius); overflow: hidden; }
    .tb-panel-head { display: flex; align-items: baseline; justify-content: space-between; gap: 1rem; flex-wrap: wrap; }
    .tb-panel-title { font-size: 1rem; font-weight: 700; color: var(--tb-text); padding: 1rem 1.25rem .75rem; }
    .tb-panel-head .tb-panel-title { padding-right: 0; }
    .tb-panel-meta { font-size: .85rem; color: var(--tb-muted); padding-right: 1.25rem; }

    /* Work queue: count | what | oldest wait | action */
    .tb-queue-row {
        display: grid; grid-template-columns: 3rem minmax(0, 1fr) 9rem auto; align-items: center; gap: 1rem;
        padding: .9rem 1.25rem; border-top: 1px solid var(--tb-line);
        color: var(--tb-text); text-decoration: none;
    }
    .tb-queue-row:hover { background: var(--tb-hover); }
    .tb-queue-row:focus-visible { outline: 2px solid var(--tb-accent); outline-offset: -2px; }
    .tb-queue-count { font-size: 1.5rem; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1; }
    .tb-queue-text { display: flex; flex-direction: column; gap: .1rem; min-width: 0; }
    .tb-queue-title { font-weight: 600; }
    .tb-queue-sub { font-size: .875rem; color: var(--tb-muted); }
    .tb-queue-wait { display: flex; flex-direction: column; font-size: .875rem; font-weight: 600; font-variant-numeric: tabular-nums; }
    .tb-queue-wait-label { font-size: .75rem; font-weight: 400; color: var(--tb-muted); }
    /* Outlined button on every row; only the top row (longest wait = do this next) gets the filled one */
    .tb-queue-go {
        min-width: 5.5rem; text-align: center; /* same width on every row, so the columns line up */
        font-size: .875rem; font-weight: 600; padding: .45rem .9rem; border-radius: 8px;
        border: 1px solid var(--tb-line); color: var(--tb-text); background: var(--tb-card);
    }
    .tb-queue-row:hover .tb-queue-go { border-color: var(--tb-muted); }
    .tb-queue-row:active .tb-queue-go { background: var(--tb-hover); }
    .tb-queue-row.is-next .tb-queue-go { background: var(--primary-600); border-color: var(--primary-600); color: #fff; }
    .tb-queue-row.is-next:hover .tb-queue-go { background: var(--primary-700); border-color: var(--primary-700); }
    .tb-queue-row.is-next .tb-queue-count { font-size: 1.85rem; }
    .tb-queue-empty { padding: 1.5rem 1.25rem 1.75rem; border-top: 1px solid var(--tb-line); }
    .tb-queue-empty .tb-queue-sub { margin-top: .25rem; }
    @media (max-width: 640px) {
        .tb-queue-row { grid-template-columns: 2.5rem minmax(0, 1fr) auto; row-gap: .4rem; }
        .tb-queue-wait { grid-column: 2; grid-row: 2; flex-direction: row; gap: .3rem; }
        .tb-queue-go { grid-column: 3; grid-row: 1 / span 2; }
    }

    /* ---------- Amounts: small "RM", tabular figures (filament/partials/money.blade.php) ---------- */
    .tb-money { font-variant-numeric: tabular-nums; font-weight: 600; white-space: nowrap; color: var(--tb-text); }
    .tb-money-cur { font-size: .72em; font-weight: 500; color: var(--tb-muted); margin-right: .15em; }

    /* ---------- Money path (MoneyPath): a vertical track like the app's deal step tracker ----------
       One grey line runs through every stage dot; the "Held by Stripe" part is drawn in teal on top of it. */
    .tb-path { position: relative; padding: .25rem 0 .75rem; }
    .tb-path::before {
        content: ""; position: absolute; left: calc(1.25rem + 5px - 1px); top: 1.1rem; bottom: 1.6rem;
        width: 2px; background: var(--tb-line);
    }
    .tb-path-aside::before { display: none; } /* the "sent back" stages are off the path: no line */
    .tb-stage-link, .tb-path-group-head {
        position: relative; display: grid; grid-template-columns: 10px minmax(0, 1fr) auto; align-items: center; gap: .85rem;
        padding: .55rem 1.25rem; color: var(--tb-text); text-decoration: none;
    }
    .tb-stage-link:hover, .tb-path-group-head:hover { background: var(--tb-hover); }
    .tb-stage-link:focus-visible, .tb-path-group-head:focus-visible { outline: 2px solid var(--tb-accent); outline-offset: -2px; }

    .tb-stage-dot {
        position: relative; z-index: 1; width: 10px; height: 10px; border-radius: 999px;
        background: var(--tb-card); border: 2px solid var(--tb-muted);
    }
    .tb-stage-label { display: flex; flex-direction: column; font-size: .9rem; min-width: 0; }
    .tb-stage-note { font-size: .75rem; color: var(--tb-muted); }
    .tb-stage-figures { display: flex; flex-direction: column; align-items: flex-end; gap: .05rem; }
    .tb-stage-count { font-size: .75rem; color: var(--tb-muted); font-variant-numeric: tabular-nums; }
    .tb-stage-figures .tb-money { font-size: .95rem; }
    .tb-path-aside .tb-stage-figures, .tb-path:not(:has(.tb-money)) .tb-stage-figures { flex-direction: row; align-items: baseline; gap: .5rem; }
    .tb-path:not(:has(.tb-money)) .tb-stage-count { font-size: .95rem; font-weight: 600; color: var(--tb-text); }
    .tb-stage.is-empty .tb-stage-label, .tb-stage.is-empty .tb-money { color: var(--tb-muted); }

    /* stage colours = real states only */
    .tb-stage-held .tb-stage-dot { background: var(--tb-teal); border-color: var(--tb-teal); }
    .tb-stage-problem .tb-stage-dot { background: var(--tb-red); border-color: var(--tb-red); }
    .tb-stage-action .tb-stage-dot { background: var(--tb-amber); border-color: var(--tb-amber); }
    .tb-stage-done .tb-stage-dot { background: var(--tb-navy); border-color: var(--tb-navy); }
    .dark .tb-stage-done .tb-stage-dot { background: var(--tb-text); border-color: var(--tb-text); }
    .tb-stage-stopped .tb-stage-dot { border-style: dashed; }
    .tb-stage.is-empty .tb-stage-dot { background: var(--tb-card); border-color: var(--tb-muted); }

    /* the held group: teal line segment + tinted band, the one place teal is a fill */
    .tb-path-group { position: relative; background: var(--tb-teal-soft); margin: .25rem 0; }
    .tb-path-group::before {
        content: ""; position: absolute; left: calc(1.25rem + 5px - 1px); top: 1.1rem; bottom: 1.1rem;
        width: 2px; background: var(--tb-teal); z-index: 1;
    }
    .tb-path-group-head { font-weight: 700; color: var(--tb-teal-text); }
    .tb-path-group-head .tb-stage-dot { width: 10px; height: 10px; background: var(--tb-teal); border-color: var(--tb-teal); }
    .tb-path-group-head .tb-money { color: var(--tb-teal-text); font-size: 1.15rem; font-weight: 700; }
    .tb-path-group-head .tb-money-cur { color: var(--tb-teal-text); }
    .tb-path-group .tb-stage-link:hover, .tb-path-group-head:hover { background: color-mix(in srgb, var(--tb-teal) 12%, var(--tb-card)); }

    .tb-path-aside-title { font-size: .8rem; font-weight: 600; color: var(--tb-muted); padding: .75rem 1.25rem 0; border-top: 1px solid var(--tb-line); }
</style>
