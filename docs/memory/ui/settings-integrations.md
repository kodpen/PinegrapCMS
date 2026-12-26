---
name: settings-integrations
description: Site Settings › Integrations as three folded rows (Application API, Uploads and logs, Google reviews) and Related screens as quiet links under them: each row's line, the switches, what stays
module: integrations_settings_fold
---

## How is the pane drawn?
- Since #12324 (2026-11-28): the four open cards with old `div.switch` switches and the Google reviews helper's old buttons became folded rows drawn in the look (owner, 2026-11-21: every old settings screen made modern).
- `includes/settings/api.php` builds the three cards and hands them to `pg_settings_fold()` (`settings-fold-rows.md`); faces, order and lines are `includes/fn/integrations_settings_fold.php`. Test: `tests/settings_integrations_fold_test.php`.
- Rows: Application API (plug, teal), Uploads and logs (cloud-arrow-up, blue), Google reviews (star, amber). Uploads and logs asks attention for a folder no longer offered, Google reviews for a failing read; else the first opens.
- "Related screens" is no row: `pg_integrations_settings_links_html()` draws a group label and one quiet small button a screen under the rows, inside `pgset-integration-links`; nothing when the user may open none (`pg_settings_integration_links()`).

## What does each row say closed?
- Application API: "On", then "HTTPS required" and "team devices may sign in" when those are on; "Off". No pill. Before the 2026.4.4 upgrade: "Arrives with the 2026.4.4 upgrade".
- Uploads and logs: `Uploads go to "<folder>"` or "No upload folder chosen", then "the log is kept N days" (a stored value under 1 reads 30, as the daily purge keeps).
- A folder moved into the Recycle Bin or the Workspace after it was chosen: the line starts `"<folder>" (no longer offered)` in place of "Uploads go to", amber pill "Choose another folder", attention. The pane's save refuses it (`pg_settings_folder_choice_ok()`); one in the bin takes no uploads (`platform/upload-folder-in-recycle-bin.md`), one in the Workspace still does.
- Google reviews: "Shown by the Google Reviews widget" with the teal pill "Connected"; else "Type the Places API key in Connections" with the grey pill "Not connected" (no attention: the widget may be unused).
- Set up but Google's last answer for a kept language failed (its cache entry marked `logged`, `pg_integrations_fold_reviews_failing()`): "Google could not be read: see the activity log", amber pill "Cannot be read", attention.

## How are the rows drawn open?
- Application API: four `pg-switch` rows (`pg_maintenance_settings_switch()`), one help line each. The three under the first sit in `#api_switches_more`, hidden with `d-none` while "Enable the application API" is off, never disabled, so they stay posted. The Application Access link ends the row.
- Uploads and logs: the folder select and the days field as before.
- Google reviews: `pg_grev_settings_connection_html()` draws a connect row (tile, name, its sentence, pill, "Manage in Connections" / "Connect in Connections"); id `pgsub-google-reviews-connection` stays.

## What stays?
- Card ids `pgset-api`, `pgset-api-storage`, `pgset-google-reviews`, `pgset-integration-links`, their search words (the heading and the section label, which the settings search shows, are the row's name), every field name and `api.save.php`.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/connections-one-place.md
