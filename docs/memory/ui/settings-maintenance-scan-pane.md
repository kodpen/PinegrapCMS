---
name: settings-maintenance-scan-pane
description: Site Settings › Maintenance scan pane: head and Scan now, the Problems row (read only), Tools and Quarantine and ignored moved in, the old places, anchors, api.php maintenance_scan_step
module: maintenance_scan_pane
---

## Where is it?
- Category `maintenance_scan` after `maintenance`, heading Running the site; `includes/settings/maintenance_scan.php`, `.save.php` (writes the schedule only), `settings_maintenance_scan.php`, help row `settings_maintenance_scan`. Built in #15403 (plan maintenance-scan, MS2).
- Drawing: `includes/fn/maintenance_scan_pane.php` (pure above "Disk and database"); `pg_maintenance_scan_view($role)` gives the head, the rows and their closed faces to the pane and to the `api.php` answers. Test `tests/maintenance_scan_pane_test.php`.

## How is the pane put together?
- The registry's description is the purpose line. The head (`#pg_mscan_head`): a `.pg-result` (tile amber with problems, teal with none, grey never scanned; title "4 problems found", "No problem found", "Not scanned yet"; line "Last scan … · 26 checks, 6,515 files, 209 records · 22 checks clean", or the phase while running) and the quiet small "Scan now" (`#pg_mscan_now`, off with "Scanning" while a run goes).
- Under the head, quiet lines: development mode (`pg_security_development_line()`, with findings) and files not judged (`pg_security_files_unjudged_text()`).
- Rows (`pg_maintenance_scan_fold_order()`): Problems (`pgset-scan`), Tools (`pgset-tools`), Quarantine and ignored (`pgset-scan-kept`), Schedule (`pgset-scan-schedule`, `settings-maintenance-scan-schedule.md`). No `card-header` in a row: the row head names it. The Schedule row is MS5's.
- `.pg-result` has only its teal frame; the head's state is in its tile.

## What does the Problems row show?
- Only the lines of `pg_maintenance_scan_list()` (`plans/maintenance-scan-problem-rule.md`). With none: "Nothing to do", teal pill "All clean" ("Clean" is already "Sade" elsewhere); never scanned: "Not scanned yet" and "Run the first scan…". Closed: "4 problems · 2 high", the worst severity's pill; a high or critical line opens the row. One count: head, row and filter count the same lines.
- A `.pg-seg` filter (All and each severity that has lines, with counts), client side. A row: tile and pill in the severity's tone, the place, detail, "found …".
- Kind `none`: the `where` sentence and a quiet button: a `settings_*.php` address "Open the setting" (the dialog takes it over), else "Open its screen". A fix above the role: "An administrator can fix this.", no button.
- A single finding keeps its own buttons (`pg_security_section_buttons()`); a grouped one names four places, "and 3 more", and "Show the 7 findings" opens the findings' own rows.
- Tick boxes, the bar and Fix the selected: `settings-maintenance-scan-fix.md`.

## How does Scan now work?
- `api.php` `maintenance_scan_step` (Manager and above, token; `includes/panel/security.php`): `pg_maintenance_scan_run(8)`, a run by hand: it moves `finished`, which the schedule counts from, and sends no alert. The answer carries head, problems, list and faces; the client draws them and asks again at once, every 3 s while busy.
- A pane arriving with its button off goes on asking (`pgMaintenanceScanResume()` from `pgInitInjected()`). A failed request toasts `data-pg-scan-failed`.
- `security_scan_act` answers with the same parts.

## What stayed at the old places?
- Updates and maintenance › Tools and Firewall and HTTPS › Security Scan are rows "Moved to Maintenance scan" with one line and the quiet "Open Maintenance scan" (`data-pg-settings`), `pg_maintenance_scan_moved_row()`; neither carries a `pgset-` id.
- `pg_settings_legacy_anchors()`: `pgset-tools`, `pgset-scan` → `maintenance_scan`, so stored links arrive; the dashboard's, the brief's and the alert's links name the new pane.

Related: docs/memory/ui/settings-maintenance-scan-fix.md, docs/memory/ui/settings-maintenance-scan.md, docs/memory/waf/security-scan-section.md, docs/memory/ui/settings-maintenance-tools.md
