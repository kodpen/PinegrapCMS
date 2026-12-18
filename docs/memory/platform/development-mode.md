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

## Which scripts does the mode pick?
- Every `<script>` of a bundle goes through `pg_js_bundle_files()` / `pg_js_bundle_urls()`, which fall back to the sources when the `.min.js` is missing. The chat's `pg_chat_script_url()` (`chat.php`, the panel chat and the Workspace nav) named `chat_backend.<suffix>.js` itself until the development mode hunt: no fallback, and an error without the constant.
- Hand-made twins (`frontend`, `chat_site`, `cross_sell`, dropzone, the jQuery UI theme) were read in step by the hunt: no string or rule of a source missing from its `.min`.
- The designer loads `assets/js/pg_fx.min.js` by name (canvas and Preview, `style_designer.src.js`), whatever the mode; the published page follows the mode (`pg_fx_inject()`).

## What does it change?
- Scripts and styles from their sources (`ENVIRONMENT_SUFFIX = 'src'`); the file integrity check off (tile and `integrity` alert); the Security Scan's `security_finding` alert not raised (`pg_ops_alert_silenced()`, `platform/ops-alerts.md`). Every other alert stays.
- The Security Scan still runs; its list (Site Settings › Firewall) and the dashboard Firewall card keep their findings, with the quiet line "Development mode is on: no alert is sent for these findings." (`pg_security_development_line()`).

## How is the switch saved?
- `includes/settings/maintenance.save.php`, by whoever may save Site Settings: only when the card was drawn (`development_mode_card`) and config.php does not set the mode. `pg_development_mode_save()` writes the row ('' removes it) and an audit row `update` / `settings` / label `development_mode` with `on` before and after; System Status forgets its cache on a change.
- A change also writes its own Site Log line, "Development mode was switched on." / "…off." (`pg_development_mode_log_line()`), as Maintenance mode does. Before, the log said only "the Updates and maintenance settings were modified", so turning the integrity check and the security alerts off read like any save (bug hunt of development mode).
- Set in config.php, the switch is drawn on and disabled with "Set in config.php (ENVIRONMENT). Change it there."; a disabled box posts nothing, so the stored value stays.

Related: docs/memory/ui/settings-maintenance.md, docs/memory/platform/ops-alerts.md, docs/memory/waf/security-scan-card.md
