---
name: bug-hunt-areas-integrations-settings-fold
description: Bug hunt of Site Settings › Integrations folded rows (integrations_settings_fold.php, 2026-12-09): a failing Google reviews read, a refused upload folder and a 0-day retention fixed; what read clean
module: integrations_settings_fold
---

## What was looked at?
- `includes/fn/integrations_settings_fold.php`, the facts `includes/settings/api.php` hands it (`prep.php`, `api.save.php`), `includes/settings/fold.php`, `pg_grev_*` in `includes/fn/google_reviews.php`, `pg_default_upload_folder()`, the API log purge. Test: `tests/settings_integrations_fold_test.php`.

## What was fixed?
- Google reviews set up but every read failing (wrong key, billing off) read "Connected · Shown by the Google Reviews widget" while the widget showed nothing. Now "Google could not be read: see the activity log", amber pill "Cannot be read", and the row opens.
- An upload folder moved into the Recycle Bin or the Workspace after it was chosen read `Uploads go to "X"` as fine, while uploads landed there and the pane's save refused the folder until another was chosen. Now "(no longer offered)", amber pill "Choose another folder", and the row opens.
- A stored retention of 0 read "the log is kept 0 days"; the daily purge keeps 30 for anything under 1, so the line says 30.

## What read clean?
- Order, names, icons and tones; every line and pill translated; lines escaped by `pg_settings_fold_row()`.
- Application API: Off says nothing of the hidden switches; Team devices only where the kind column exists; the line before 2026.4.4.
- A deleted folder reads "No upload folder chosen", as uploads go to the topmost folder.
- Rights: the pane, Connections' Google reviews page and Related screens share the pane's gate (`pg_settings_may_open('api')`); each link keeps its own screen's gate.

## What was left?
- Connections' own Google reviews state (`connections_registry.php`, `pg_grev_configured()`) still says Connected for a failing read; outside this area.
- A lost encryption key makes the stored key unreadable: the row reads Not connected, as the widget shows nothing.

Related: docs/memory/ui/settings-integrations.md, docs/memory/workflow/bug-hunt.md
