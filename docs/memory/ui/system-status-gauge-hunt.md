---
name: system-status-gauge-hunt
description: Bug hunt of the System Status gauge and chips (health_gauge.php, widget 2, the new dashboard's card): the Software Update link on hosting fixed, what read clean, three issues left
module: health_gauge
---

## What did the hunt cover?
- `includes/fn/health_gauge.php` whole; the parts of `includes/dashboard/widgets/widget_2.php` and `includes/dashboard/v2/page_status.php` that draw the gauge and chips; the score and cache of `get_system_status_checks()` (`includes/fn/system_status.php`); `pgHealthReload` in `backend.src.js`; the score handling of `pg_health_flow.js`.

## Which links does a chip drop, and for whom?
- `pg_system_status_href_for($href, $role, $hosted)` (pure) is the one gate: Repair Software only for an administrator off hosting, the Backup Manager for the roles of `pg_backup_role_allowed()`, Software Update (`software_update.php`) for no hosted site. `pg_system_status_chips()` passes `pg_hosted()`.
- Fixed (#PRNUM): on a hosted site the new card's Software Update chip, and its "Open it" under the one-signature row, opened "Software updates are managed by the hosting platform."

## What read clean?
- Score: `pg_system_status_score()` clamps to 0–100 and reads 100 when no scored check ran; each weighed title counts once in `$possible`; the Scheduled Tasks extra charge adds to `$possible` too.
- Gauge: bands cut under 25/50/80/90 in both palettes; the dial's score attribute and the flow script clamp; the gradient axis guards a zero length; no division by the score.
- Cache: ten minutes, shape `v` 6, recomputed when the server rules file changes, not written by a background run; per install (`data/temp`), translated once per site; alert rows are linked per reader at draw time.
- Callers: role < 3 on both dashboards; every other chip link (`database_engine.php`, the settings sections) opens for Manager and above, Designer (1) included; chip ids are unique per list (`system_status_detail_` / `system_status_more_`).
- `pg_health_flow.js`: score clamped, alert red capped.

## What was left as issues?
- #17031: widget 2's jobs column (`pg_maintenance_tools_list()`) and the brief's health advice still link Software Update on hosting; they should call `pg_system_status_href_for()`.
- #17032: the Incoming E-mail chip links Mailboxes, gated by the Workspace settings right, which a role cannot tell.
- #17033: grey chips that still cost weight (development mode's File Integrity, a missing backup with automatic backup off), against the "grey takes nothing" rule; a decision.
