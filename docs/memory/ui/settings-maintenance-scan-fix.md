---
name: settings-maintenance-scan-fix
description: Site Settings › Maintenance scan, Fix the selected: tick boxes, the bar, the confirm with its effects, api.php maintenance_scan_fix, each line's result, refusals, the time budget, the shared fix jobs
module: maintenance_scan_fix
---

## Where is it?
- `includes/fn/maintenance_scan_fix.php` (plan, confirm, run, the fix jobs); the boxes and the bar in `maintenance_scan_pane.php`; client in `backend.src.js`. Built in #15407 (plan maintenance-scan, MS3). Test `tests/maintenance_scan_fix_test.php`.

## Which lines have a box?
- `pg_maintenance_scan_tickable()`: kind `safe` (drawn ticked) or `asks` (unticked) for this person. Kind `none` and a fix above the role show a dash in the box's slot (`.pg-mscan-tick`). Clean Up is `asks` (#15413): its delete runs from the box (`settings-maintenance-scan-clean-up.md`).
- A redraw after Scan now keeps the person's ticks for lines still there (client).
- The bar (`pg_maintenance_scan_fix_bar_html()`): "4 selected", Select all / Select none (only boxed lines), "Fix the selected" ("Fix the selected one" at 1), off at 0. No bar when no line has a box.

## When does the confirm open?
- Only when a ticked line asks. `pg_maintenance_scan_fix_confirm_html()`: rose tile, "Fix 3 problems?", a red line per file moved to quarantine and for Turn it off (`pg_maintenance_scan_fix_effects()`, carried on the box), green "Safe fixes run as they are" when a safe line is ticked too, blue "A quarantined file can be put back with Restore" for a quarantine; Cancel quiet, danger "Fix 3 problems".
- Any Ignore ticked adds "Why are they ignored?" (255); the button stays off until it is filled.

## What does maintenance_scan_fix do?
- `includes/panel/security.php`: POST only (405 otherwise), Manager and above, token. Ticks come from the request (`ids`) only.
- `pg_maintenance_scan_fix_run()`: the scan's lock (waits up to 10 s, else `busy` and the client asks again in 3 s); reads the lines again (`pg_maintenance_scan_list(0)` on the row read fresh); `pg_maintenance_scan_fix_plan()` runs safe first, then asks, and refuses: `settled` ("Already settled", not counted as refused), `none`, `role`, `clean_up`, `protected` (Quarantine of `file_server_config`), `note`.
- Each fix runs within 8 s (`PG_MAINTENANCE_SCAN_FIX_SECONDS`, at least one a call); the rest answer `later` ("Not run yet") and the client sends them again with the counts so far (`before`), so the result line counts the whole run.
- Fixed lines leave the stored state at once (`pg_maintenance_scan_fix_state_after()` on the row read anew: a schedule saved meanwhile stays; a fixed check counts clean), so the head, the row's pill and a second person (who gets "Already settled") follow. Then `pg_system_status_forget()` and one Site Log line with the counts.

## Which function does each fix call?
- Web Server Rules: `pg_maintenance_job_server_config()` (`pg_server_config_repair(true)`). Write Permissions: `pg_maintenance_job_write_permissions()` (`pg_write_permission_repair()`). CA Certificate Bundle: `pg_maintenance_job_ca_bundle()` (`pg_ca_bundle_update()`). Database Health: `pg_maintenance_job_database_deep()` (`check_and_repair_database_tables(true)`, fixed only when no table stays broken). Visitor Records: `…-scan-ways.md`.
- The System Status widget's actions (`includes/panel/system.php`) call the same jobs, so the single buttons and a ticked line cannot drift.
- A finding: `pg_security_finding_act()` for Quarantine, Ignore and Turn it off; a group one finding at a time, a finding no longer open passed over.

## What does a row show?
- While it runs: its box off, a spinner and "Fixing" in place of its sentence. Then "Repaired" (teal; "Fixed" is "Sabit" in Turkish), or "Could not be fixed" (rose) with the reason; a failed or refused line keeps its box. A fixed line leaves at the next draw. Above it `#pg_mscan_result` (`role="status"`): "3 fixed, 1 could not be fixed".

Related: docs/memory/ui/settings-maintenance-scan-pane.md, docs/memory/ui/settings-maintenance-scan.md, docs/memory/ui/settings-maintenance-scan-problem-rule.md
