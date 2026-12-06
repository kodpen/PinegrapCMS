---
name: dashboard-system-status-gauge
description: The System Status gauge, check chips and Release Notes dialog shared by dashboard widget 2 and the new dashboard's card: functions, the two palettes, what stays byte for byte, the fixtures test
module: health_gauge
---

## Where is the System Status gauge drawn from?
- `pg_health_gauge($score, $palette, $alert)` in `includes/fn/health_gauge.php`: the `.pg-health` block (colour band, gradient laid along the arc, pixel matrix and its clip, groove, glow layers, readout) and the script that pauses an off-screen dial. Owner (2026-11-01): the new dashboard keeps this gauge, not the design's dot half ring.
- `$alert` and the loader `pg_health_gauge_flow_script()` printed after the gauge belong to its flow, the animation of the bar (`system-status-gauge-flow.md`).
- `pg_health_gauge_band($score, $palette)` (pure): a band's four stops for a dark card, four for a light one and the number's ink for each. Bands are cut under 25, 50, 80 and 90. `'classic'` is widget 2's palette and the default; `'dash'` is the new dashboard's (`dashboard-v2-status-card-look.md`). A palette changes only the custom properties on `.pg-health`, never the drawing.
- `pg_system_status_chips($checks, $role, $detail_prefix)`: one chip per check, sorted fail, warn, priority, rest (`pg_system_status_order()`, pure); detail rows open under the chip in a panel `<prefix><slot>`, so a second chip list on one page passes its own prefix; `software_repair.php` is dropped for whoever that screen refuses (`notification-links.md`). `pg_system_status_detail_row()` draws a detail row for the chips and for widget 2's job panels.

## How does an opened chip's row fit the card?
- The sentence wraps (`.pg-job-panel-text`, no `text-truncate`); the time stays on the right, level with the first line (`align-items: flex-start`). `min-width: 0` on `.pg-job-slot` (backend.src.css) and on `.pg-dash-status-checks`, `.pg-dash-status-more[open]`, `.pg-dash-status-more-list` (pg_dash.src.css): before, an unwrapped row set the width of the whole chip list and ran past a 340 px card (#13007).
- A chip that opens rows ends its panel with its check's `href` as an "Open it" `.pg-job-btn`, before the Fix, Repair Software gated as on a link chip. Before #13707 the new card dropped it: a Payment Mode chip with rows led nowhere.
- A row may bring its own `word` (in place of OK / Warning / Problem) and `href`; a `warn` row's dot is amber. The Alerts chip's rows and its note: `platform/ops-alerts-status-chip.md`.
- `pg_changelog_dialog()` (`includes/fn/system_status.php`): the Release Notes dialog and its header button, built once by `welcome.php` and by the new card (its "Changes" button).

## What keeps widget 2 the same?
- The code moved as it was (#4756). `tests/dashboard_v2_status_test.php` compares the functions with `tests/fixtures/health_gauge/` (gauge at 0, 44, 100; chips for roles 0 and 2), written by widget 2's own code before the move. Change the gauge on purpose: write the fixtures again and say so in the PR, as #12990 did when the dial began to carry `data-pg-health-score`.
- The new card asks for its palette by argument, so widget 2's output did not change when the card's colours did (#8448).
- The SVG ids (`pg_health_gradient`, `pg_health_cell_clip`, …) are fixed, so one page draws one gauge; the two dashboards never share a page.

## How does the new dashboard's card differ?
- `includes/dashboard/v2/page_status.php`: role < 3 as widget 2; every check is a chip, the jobs too (the card has no jobs column; a job chip links where its widget 2 line does); its own popover binding on the card (`.status-popover`, hover and focus).
- Its look (palette, score, the light by card style, lights off, which chips stay in sight): `dashboard-v2-status-card-look.md`.
- Look: `pg_dashboard_v2_look()` reads the person's `look` JSON over the site's Appearance values; `main#content` takes `data-widget-theme`, `data-panel-backdrop` (the backend.src.css backdrop rules apply as is) and `pg-dash-compact` / `pg-dash-calm`.
