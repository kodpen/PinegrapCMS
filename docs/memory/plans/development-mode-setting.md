---
name: development-mode-setting
description: Plan (owner 2026-12-06): development mode switched on from Site Settings › Updates and maintenance as well as from config.php, and no security alert sent while it is on; one step, DM1
priority: 6
---

## What is asked?
- Owner (2026-12-06, in the architect's window, agent channel message 903, with the alert mail "The security scan found a serious problem … 45 open finding(s)" from dev.pinegrap.com): "Geliştirme modu eskiden config den ayarlanıyordu, ayarlar sayfasına da bir düğme koyalım development modu ayarlardan etkinleştirilebilsin, etkinken güvenlik uyarıları gönderilmesin".
- Recorded with the architect's readings in `workflow/decisions-made-product-180.md`.

## What is there today?
- `define('ENVIRONMENT', 'development')` in `data/config.php` is the only switch. Eight places read the constant: `init.php` and `router.php` (`ENVIRONMENT_SUFFIX`, source or built scripts), `get_page_content.php` (`software_environment`), `fn/output.php` (the "Development" mark in the user menu), `fn/system_status.php` (the Directory File Integrity tile), `fn/ops_alerts.php` (the `integrity` alert is skipped), `templates/si.php`, `install/index.php`.
- The `security_finding` alert (`pg_ops_alerts_check_security()`) does not read it: a checkout under development differs from the release reference, so the scan's file rules find it every day and the alert is mailed every day.

## Which step?
- DM1 (M, `free`) Development mode as a setting, and the security alerts silent while it is on.

## What does DM1 build?
- One reader, `pg_development_mode()`, in a module of its own under `includes/fn/`: true when config.php says `development` or the setting is on. Every place above but the installer asks it; `ENVIRONMENT_SUFFIX` is defined where the setting can already be read.
- The setting is a `config_text` row (`pg_config_text()` / `pg_config_text_save()`). No schema step.
- While the mode is on the `security_finding` alert is not raised, as `integrity` is not today: no bell row, mail, device banner or chat line. The Security Scan keeps running and its screen and dashboard card keep their findings, with one quiet line "Development mode is on: no alert is sent for these findings." Every other alert stays.
- Turning it on or off writes an audit row (`pg_audit()`), saved by who may save Site Settings today.
- Tests: the reader for the constant and the setting, each alone and together; the alert pass with the mode on and off.
- Memory: a new `platform/development-mode.md`; the `integrity` and `security_finding` lines of `platform/ops-alerts.md`.

## How is the screen put together?
- Site Settings › Updates and maintenance: a folded row "Development mode" after "Maintenance mode" (`ui/settings-maintenance.md`, `pg_maintenance_fold_order()`), with an icon of the look.
- Closed it says "Off"; "On" with the amber pill; "On, set in config.php" with the amber pill.
- Opened: one `pg-switch` row "Development mode" as the rows of `ui/settings-maintenance-open-rows.md`, and under it in quiet text what it changes: "Scripts and styles are served from their sources.", "The file integrity check is off.", "No security alert is sent." and "For a site under development only."
- When config.php sets the mode the switch is on and disabled, with the line "Set in config.php (ENVIRONMENT). Change it there."
- Every part is the pane's own: the folded row, the switch row, the pill, quiet text. The step opens the pane on a sandbox, light and dark, and fills "Screen check".
