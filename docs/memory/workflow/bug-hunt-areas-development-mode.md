---
name: bug-hunt-areas-development-mode
description: Bug hunt of development mode as a setting (2026-12-08, #14242, plan development-mode-setting DM1): one fault fixed on the switch row, what read clean, the screens on a sandbox
---

## What was the area?
- `includes/fn/development_mode.php` (the reader, the quiet setting read, the save and audit), `includes/fn/maintenance_settings_fold.php` and `maintenance_settings_open.php` (the folded row and the switch row), `includes/settings/maintenance.php` and `maintenance.save.php`.
- The development parts of `includes/fn/ops_alerts.php`, `router.php`, `init.php`, `get_page_content.php`, the dashboard Firewall card (`includes/dashboard/v2/cards/firewall.php`, `assets/js/pg_dash_cards_security.js`). Memory: `platform/development-mode.md`.

## What was fixed?
- With the switch off, Site Settings › Updates and maintenance › Development mode said "The file integrity check is off." and "No security alert is sent." as the site's state: the lines describe what the mode does. A lead line "While it is on:" now stands before them (`pg_maintenance_settings_development()`). Test: `tests/development_mode_test.php`.

## What read clean?
- The reader: config.php alone, the setting alone, both; the setting read once a request after `db_connect()`, quiet without a connection or table; `router.php` asks it only on its error page, after `functions.php` is loaded.
- The save: only when the card was drawn and config.php does not set the mode; '' deletes the row; the cache is forgotten after a write; one audit row `update` / `settings` / `development_mode`; System Status forgotten on a change; a refused save (maintenance end time) writes nothing.
- The alert pass: `integrity` and `security_finding` quiet while on, every other code speaks; no other path raises `security_finding`.
- Every `ENVIRONMENT_SUFFIX` file has both a `.src` and a `.min` copy, so the switch breaks no script or stylesheet.

## What was seen on the sandbox?
- Off, on (saved through the pane: the row, the audit line and `frontend.src.js` on the site) and set in config.php (switch on and disabled, "On, set in config.php"), light and dark, 1,440 and 390 px; the dashboard's Security Scan part with a critical, a high and a medium finding and the quiet line. No script error, no PHP warning.

## What was seen and left?
- The quiet line "Development mode is on: no alert is sent for these findings." shows over any open finding, a medium or low one too, which is never alerted in any mode; the scan's list (`security_scan_section.php`) does the same. Left as built.
- The switch row's label is quieter than its help lines in dark; the Maintenance mode row is drawn the same way, so it is the pane's pattern.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/development-mode.md
