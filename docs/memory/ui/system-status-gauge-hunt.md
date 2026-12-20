---
name: system-status-gauge-hunt
description: Bug hunt of the System Status gauge and chips (health_gauge.php, widget 2, the new dashboard's card): the one link gate for reader and host, what read clean, the grey-cost follow-up
module: health_gauge
---

## What did the hunt cover?
- `includes/fn/health_gauge.php` whole; the parts of `includes/dashboard/widgets/widget_2.php` and `includes/dashboard/v2/page_status.php` that draw the gauge and chips; the score and cache of `get_system_status_checks()` (`includes/fn/system_status.php`); `pgHealthReload` in `backend.src.js`; the score handling of `pg_health_flow.js`.

## Which links does a chip drop, and for whom?
- `pg_system_status_href_for($href, $role, $hosted, $mailboxes = true)` (pure) is the one gate: Repair Software only for an administrator off hosting, the Backup Manager for the roles of `pg_backup_role_allowed()`, Software Update (`software_update.php`) for no hosted site, the Mailboxes card (`#pgset-ws-mail`, `pg_system_status_mailboxes_href()`) only when `$mailboxes` is true.
- Its callers: `pg_system_status_chips()` (both dashboards), widget 2's Maintenance and tools column (`pg_maintenance_tools_list($facts, $role, $hosted = null, $mailboxes = true)`, null reads `pg_hosted()`), the brief's health advice (`pg_dashboard_brief_health_advice($checks, $role, $hosted, $mailboxes)`). A new place that draws a check's href passes it through this gate.
- `$mailboxes` is the reader's `pg_system_status_mailboxes_open($user)`: the Mailboxes tab is gated `'mail'` (the Workspace settings right, not a role) and the checks are cached for every reader, so widget 2, the new card and the brief ask it at draw time.
- Fixed (#17041): on a hosted site the new card's Software Update chip, and its "Open it" under the one-signature row, opened "Software updates are managed by the hosting platform."
- Fixed (#17031, #17032): widget 2's jobs column and the brief still linked Software Update on hosting (each gated by hand, knowing only Repair Software and the Backup Manager); the Incoming E-mail chip, its "Open it" and its jobs line linked Mailboxes for a reader without the Workspace settings right. Tests: `tests/system_status_reader_links_test.php`.

## What read clean?
- Score: `pg_system_status_score()` clamps to 0–100 and reads 100 when no scored check ran; each weighed title counts once in `$possible`; the Scheduled Tasks extra charge adds to `$possible` too.
- Gauge: bands cut under 25/50/80/90 in both palettes; the dial's score attribute and the flow script clamp; the gradient axis guards a zero length; no division by the score.
- Cache: ten minutes, shape `v` 6, recomputed when the server rules file changes, not written by a background run; per install (`data/temp`), translated once per site; alert rows are linked per reader at draw time.
- Callers: role < 3 on both dashboards; every other chip link (`database_engine.php`, the settings sections) opens for Manager and above, Designer (1) included; chip ids are unique per list (`system_status_detail_` / `system_status_more_`).
- `pg_health_flow.js`: score clamped, alert red capped.

## What came of the issues it left?
- #17033, grey chips that cost weight: fixed, a grey chip costs nothing (`system-status-hunt.md`, "What does a chip's colour cost?").
