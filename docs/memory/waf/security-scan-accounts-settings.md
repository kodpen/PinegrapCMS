---
name: security-scan-accounts-settings
description: Security Scan rules on accounts and settings: new staff account or key, world-writable core folder, risky PHP settings, PHP security fixes, public System Info page; places, severities
module: security_scan_accounts
---

## Where are they?
- `includes/fn/security_scan_accounts.php`; tests `tests/security_scan_accounts_test.php`. Model: `security-scan-findings.md`. Overview: `security-scan-overview.md`.
- `pg_security_accounts_scan($now)` reads the rows and the server and returns every sighting; the rules themselves are pure (`pg_security_accounts_sightings()`, `pg_security_settings_sightings($env)`).

## Which rules, places and severities?
- `account_new_admin` (high) / `account_new_designer` (medium), place `user:<id>`: role 0 or 1 with `user_created` inside the last 30 days (`PG_SECURITY_NEW_WINDOW`), or raised to the role inside them. `user_created` 0 (made before the column) is never new by creation.
- Architect (2026-11-26, request 3046): an old account raised to Administrator or Designer is a new staff account, so it is reported (#11801); the rule had read `user_created` only.
- How: `config_text` row `security_scan_staff_roles`, JSON user id => `role`, `since`, roles 0 and 1 only; no name or address. `pg_security_staff_roles_track($users, $stored, $now)` (pure) gives the sightings and the next map; `pg_security_accounts_scan()` reads and saves the row in the joined run's accounts step.
- Map rules: no row yet stores every account with since 0 (the first scan reports nobody); a new id, or Designer now Administrator, gets since = now; same role or Administrator lowered to Designer keeps since; an id no longer 0 or 1 is dropped, so lowered then raised again reopens.
- A since inside 30 days is a sighting of the same kind and place, detail `raised`; when `user_created` inside 30 days already gives the account's sighting, nothing is added.
- `api_key_new` (medium), place `api_app:<id>`: an active `server` application made inside 30 days (not device or OAuth).
- `api_key_new` is an info kind (`pg_security_info_kinds()`): recorded, but every reader leaves it out, stored rows too, no migration (`pg_security_kind_is_problem()`, `pg_security_problem_kinds_sql()`; `security_scan_info_kinds_test.php`); the Maintenance scan says it in one info line (`ui/settings-maintenance-scan-problem-rule.md`). Owner (2026-12-19): a key the team created is expected work, not a fault; it stays visible as information (message 4314, PR #16876).
- `core_folder_writable` (high): the "others" write bit on the software folder (place `setting:software_folder`) or `includes`, `includes/fn`, `includes/api`, `includes/migrations`, `install`, `assets` (path places). Owner's write is no finding; `data/` and uploads are not code. Skipped on Windows.
- `php_allow_url_include` (high), `php_display_errors` (low, not when `stderr`), places `setting:<name>`.
- `system_info_public` (critical), place `setting:system_info_public`: the switch "Public System Info page" is on (`pg_system_info_public()`, `platform/system-info-page.md`). Its row has "Turn it off" (`security-scan-section.md`).
- `php_security_fixes` (place `setting:php_version`): `pg_php2shell_status()` as System Status reads it; missing critical, unknown medium, likely_fixed passes (`platform/system-status-php-security-fixes.md`).

## What does a finding hold?
- `detail` is JSON facts: `created` (`name` for a key), `raised`, `mode`, or `version`/`state`/`fixed_in`. No user name or e-mail.
- `pg_security_accounts_reason($kind, $detail)` and `pg_security_accounts_advice($kind, $detail)` (a `raised` account: lower the role) give the reason and "What to do" translated ('' for another module's kind); the section escapes them (`pg_security_rule_text()`).
- A new or raised account or a key stops being seen after 30 days, so a full scan marks it gone; Ignore acknowledges an account sooner.

## How does it join the scan?
- The joined run `pg_security_scan_run()` records `pg_security_accounts_scan()` last, then marks this module's unseen findings gone (`security-scan-section.md`).
