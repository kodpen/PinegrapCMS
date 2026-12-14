---
name: settings-maintenance-scan-ways
description: Maintenance scan Problems line ways out: "Open the setting" in the dialog, "Open Software Update", Backups, Database Engine; the list under a line; visitor records trimmed in place; dashboard links
module: maintenance_scan_pane
---

## Where does a line with no fix lead?
- `pg_maintenance_scan_way_out($href, $role, $hosted, $may_open)` (`includes/fn/maintenance_scan_pane.php`, pure): a `settings_<pane>.php#<row>` address is a button `data-pg-settings` / `data-pg-settings-section` "Open the setting", opened inside the dialog, never a page load; a row of this section is `data-pg-set-goto`; an old anchor of `pg_settings_legacy_anchors()` arrives at its card (`settings_maintenance.php#pgset-tools`).
- A screen of work of its own keeps a link named for it (`pg_maintenance_scan_screens()`): "Open Software Update", "Open Backups", "Open Database Engine", "Open Repair Software"; another screen "Open its screen". The line still says what is wrong (`detail`) and since when ("found …").
- A check with no address of its own that a setting settles takes its row from `pg_maintenance_scan_setting_rows()` (Password Hint, Strong Password, CAPTCHA, firewall, bot filtering, IndexNow); before, its line said "settled on the server". Its sentence: "Not fixed with one click: open the setting to decide it."
- Offered only to who may use it (`notification-links.md`): Repair Software to an administrator off hosting; a pane by `pg_settings_may_open()` on the person (`pg_maintenance_scan_view($role, $user)`). Otherwise no button.

## What is listed under a line?
- A check's detail rows travel with it (`pg_maintenance_scan_rows()`, label and when, at most `PG_MAINTENANCE_SCAN_ROWS`): the missing rules (Web Server Rules), the folders and files that refuse a write (Write Permissions), the tables that need repair (Database Health, rows added in `get_system_status_checks()`). Drawn as the Tools row draws facts (`pg_maintenance_scan_line_rows_html()`); a one-word label (path, table) in monospace.
- A line's text is not clamped (`#pg_mscan_rows .pg-list-row-text`): the list recipe's two lines cut it off at 390 px.

## How are visitor records trimmed?
- Visitor Records is `asks` (`visitor_cleanup`, manager) while records older than the kept period exist (`pg_maintenance_scan_visitor_trim()`, read in the run's tools phase only when the check warns); the line lists "Records older than 90 days: 1,200". Without such records, or no period, it is `none` with "Open Database Engine".
- The fix runs `pg_visitor_cleanup_run()` for one step a call, as Database Engine's "Clean up visitor records now"; a step that leaves more answers `later` and the client sends it again. The confirm names the records removed.

## Where do the dashboard and the greeting lead?
- The System Status card's "Tools" opens `settings_maintenance_scan.php#pgset-tools`. A chip of Web Server Rules, Write Permissions, CA Certificate Bundle or Database Health in warn or fail gets "Open it" to the Problems row (`pg_dashboard_v2_status_scan_links()`, role 2 and above); its Fix (`pg_maintenance_tools_fixes()`) still runs in the card.
- The greeting's deep database check line names "Tools in the Maintenance scan" (`pg_dashboard_brief_deep_check()`). The old dashboard's widget is not redrawn: its links arrive through the legacy anchors.

## Why?
- Owner (2026-12-13): "bu tarz bakım zıplamalarını bitirelim" (`workflow/decisions-made-product-228.md`). Plan maintenance-scan MS6 (#15428). Tests: `tests/maintenance_scan_ways_test.php`.

Related: docs/memory/ui/settings-maintenance-scan-pane.md, docs/memory/ui/settings-maintenance-scan-fix.md, docs/memory/ui/settings-maintenance-tools.md
