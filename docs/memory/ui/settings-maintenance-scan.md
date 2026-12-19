---
name: settings-maintenance-scan
description: Maintenance scan model (Site Settings "Maintenance scan"): problem lines from checks, tools and findings, the fix-kind map, the joined run, the config_text row maintenance_scan
module: maintenance_scan
---

## What is it?
- `includes/fn/maintenance_scan.php`: one list of what maintenance finds wrong (plan maintenance-scan, MS1). The pane that draws it: `settings-maintenance-scan-pane.md` (#15403). Test: `tests/maintenance_scan_test.php`.
- Binding rule: `settings-maintenance-scan-problem-rule.md`; decisions `workflow/decisions-made-product-228.md`, `-229.md`.

## What is a problem line?
- Only a check in `fail` or `warn` (`pg_maintenance_scan_from_checks()`), Clean Up while a retired release place of `pg_clean_up_file_list()` is on the disk (`data/temp` and a PHP `error_log` are left out), and an open `security_finding` row. A healthy or n/a check, a tool with nothing wrong, a quarantined, ignored or gone finding give no line.
- A check and the tool that repairs it are one line (the check's words, the tool's fix). More than three open findings of one kind (`PG_MAINTENANCE_SCAN_GROUP_OVER`) are one line `security:<kind>` with `count` and `items` (finding id, place).
- Fields: `pg_maintenance_scan_line()`; `id` is `check:<key>`, `tool:clean_up` or `security:<kind>[:<place>]`.
- Severity: a failed check high, a warned check warning; a finding by its own severity, low as warning. Order: worst first, then oldest, then id.

## Which fix kind does each key get?
- `pg_maintenance_scan_fix_map()`, keyed check / tool / security. The test fails for a check title of `get_system_status_checks()` (its `$makeIcon()` tokens), a key of `pg_maintenance_tools_list()` or a finding kind with no entry.
- `safe`: Web Server Rules (`server_config_repair`, administrator), Write Permissions (`write_permissions_repair`, administrator), CA Certificate Bundle (`ca_bundle_update`, administrator), Database Health (`database_deep_check`, manager). Safe only while the tool list offers its button (read with role 0); else `none`.
- `asks`: Clean Up (`clean_up`, manager); Visitor Records (`…-ways.md`); every finding kind, manager and above: `quarantine` when `pg_security_quarantinable()`, `turn_off` for `system_info_public`, else `ignore` (so `file_server_config` is Ignore only).
- `none`: every other check; `where`: the check's `href`, a sentence. Tools that are never a line (kind ''): `database_deep_check`, `purge_cache`, `ca_bundle_update`, `storage`, `push`.
- A person whose role is below the fix's (`pg_maintenance_scan_for_role()`) gets `none` and "An administrator can fix this." / "A manager can fix this." in `where`.

## How does the run work?
- `pg_maintenance_scan_run($budget)`: `GET_LOCK('pg_maintenance_scan_<md5 of DATABASE()>', 0)`, a second caller answers busy. Phases `checks` (`pg_system_status_forget()`, then `get_system_status_checks()`), `tools` (`pg_maintenance_tools_facts()` built from the same checks, kept in the state's `work`), `security` (`pg_security_scan_run()` with what is left of the budget; its own lock and cursor), `done`.
- A call cut short keeps its phase (`pg_maintenance_scan_begin()`); the next goes on there.
- At done: the lines that are not findings, the counts (lines after the merge, by severity, checks read, checks clean), `finished`, and `found_at` kept per id from the run before (an id not seen again is dropped). Findings are read live by `pg_maintenance_scan_list($role)`, never copied into the row.
- It calls no fix and deletes nothing. A scheduled run may send the alert `maintenance_scan` (`settings-maintenance-scan-schedule.md`).

## Where is the state?
- `config_text` row `maintenance_scan` (`PG_MAINTENANCE_SCAN_STATE`), JSON: `schedule` (daily, weekly, monthly, manual; default daily), `started`, `phase`, `finished`, `counts`, `lines`, `found_at`, `work`, `told`; `pg_maintenance_scan_state()`.
- `pg_config_text()` caches a request: use the state the run returns; `pg_maintenance_scan_list($role, $state)` takes it, and the pane reads the rows fresh (`pg_maintenance_scan_row_now()`).
