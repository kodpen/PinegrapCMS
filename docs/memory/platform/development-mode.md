---
name: development-mode
description: Development mode from config.php or the Site Settings switch: the reader pg_development_mode(), what it changes (sources, no integrity check, no security alert), the save and audit
module: development_mode
---

## How is development mode switched on?
- Either `define('ENVIRONMENT', 'development')` in `data/config.php`, or the switch Development mode in Site Settings › Updates and maintenance (a `config_text` row `development_mode` = `1`; no schema). Either one is enough.
- Owner (2026-12-06): the switch in Site Settings, and no security alert while the mode is on (`workflow/decisions-made-product-180.md`, plan development-mode-setting DM1).

## Who reads it?
- Only `pg_development_mode()` (`includes/fn/development_mode.php`): `init.php` and `router.php` (`ENVIRONMENT_SUFFIX` src/min), `get_page_content.php` (`software_environment`), `fn/output.php` (the Development mark of the user menu), `fn/system_status.php` (the Directory File Integrity tile), `fn/ops_alerts.php`, `templates/si.php`. The installer still reads the constant alone. `tests/development_mode_test.php` refuses a direct `ENVIRONMENT == 'development'` in these files.
- `init.php` defines `ENVIRONMENT_SUFFIX` after `db_connect()`, since the switch lives in the database.
- The setting is read with a quiet raw query (`pg_development_mode_setting()`), once a request: the router's error page asks while the database may be gone, and a failed read is off, never an error page.

## What does it change?
- Scripts and styles from their sources (`ENVIRONMENT_SUFFIX = 'src'`); the file integrity check off (tile and `integrity` alert); the Security Scan's `security_finding` alert not raised (`pg_ops_alert_silenced()`, `platform/ops-alerts.md`). Every other alert stays.
- The Security Scan still runs; its list (Site Settings › Firewall) and the dashboard Firewall card keep their findings, with the quiet line "Development mode is on: no alert is sent for these findings." (`pg_security_development_line()`).

## How is the switch saved?
- `includes/settings/maintenance.save.php`, by whoever may save Site Settings: only when the card was drawn (`development_mode_card`) and config.php does not set the mode. `pg_development_mode_save()` writes the row ('' removes it) and an audit row `update` / `settings` / label `development_mode` with `on` before and after; System Status forgets its cache on a change.
- Set in config.php, the switch is drawn on and disabled with "Set in config.php (ENVIRONMENT). Change it there."; a disabled box posts nothing, so the stored value stays.

Related: docs/memory/ui/settings-maintenance.md, docs/memory/platform/ops-alerts.md, docs/memory/waf/security-scan-card.md
