---
name: system-status-links-exist
description: Every link System Status, the bell and the operations alerts write names a panel file that exists; a settings card is linked through pg_settings_link(), never through the retired settings.php (#23321)
module: system_status
---

## Which address does a System Status row take for a setting?
- `pg_settings_link('<category>', 'pgset-<card>')`, with `OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/'` before it where the row needs a whole address. The Site Settings window opens from it, and without the window it is a real screen.
- `settings.php` is retired and in no package. `fromUrl()` in `backend.src.js` still opens the window for an old `settings.php` link, but only without a fragment or with a `pgset-`, `pgsub-` or `ws-` one. The "Tax zone · Missing" row named `settings.php#organization_state`, a field's id, so its click ended on "Page Not Found" (404).

## Where do the two rows lead now?
- "Tax zone · Missing" (zones by state, no Organization State): Site Settings › General › Organization.
- The bell's "An update changed EU VAT rates.": Site Settings › E-Commerce, the Store card, which holds "Rates by the buyer's country".

## What keeps it so?
- `tests/system_status_links_exist_test.php` reads every string of `includes/fn/*_status.php`, `health_gauge.php`, `ops_alerts.php`, `settings_home_lines.php` and `includes/notifications.php` that begins with a panel file: the file exists, and a fragment is an `id` its screen draws. An address built by a function is not read. The `pgset-` cards are `tests/settings_deep_links_test.php`'s.

## Why does the upgrade screen have a text for one version?
- `pg_install_ui_versions_count($count, $done)` (`includes/install/states.php`): "1 version is applied" / "1 version was applied", as the verb changes too; the streamed run picks the same text in `install/index.php`. Before, both read "1 versions …".

Related: docs/memory/ui/notification-links.md, docs/memory/ui/panel-count-text.md, docs/memory/platform/system-status-check-rules.md
