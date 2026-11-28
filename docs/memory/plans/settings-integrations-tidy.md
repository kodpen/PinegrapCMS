---
name: settings-integrations-tidy
description: Plan: Site Settings › Integrations as folded rows (Application API, Uploads and logs, Google reviews) with "Related screens" as a link group, steps SI1 and SI2
priority: 6
---

## What is asked?
- Owner (2026-11-21): every old settings screen made modern. Integrations is four open cards with old `div.switch` switches; the survey also names old buttons in the Google reviews helper (`settings-tidy-census-order.md`). Drawn closed: `ui/settings-last-panes-drawing.md`, board A.

## What is there today? (`includes/settings/api.php`, 175 lines, read 2026-11-28)
- `pgset-api`: the switches "Enable the application API" (`api_enabled`), "Require HTTPS" (`api_require_https`), "Publish the API description without credentials" (`api_openapi_public`), "Team devices" (`api_team_devices`); a sentence with the link "Application Access".
- `pgset-api-storage` ("Uploads & Logs"): Upload Folder (`api_upload_folder_id`), Log Retention in days (`api_log_retention_days`, 1 to 3650).
- `pgset-google-reviews`: the connection block of `pg_grev_settings_connection_html()` (`includes/fn/google_reviews.php`), the key typed in Connections.
- `pgset-integration-links`: "Related screens", `pg_settings_integration_links()`.
- Before the 2026.4.4 upgrade has run, the first card holds one note.

## What must it never do?
- Change a field's name, id or value, a settings key, `api.save.php` or what a save writes; one Save a pane; the four card ids, anchors and search words stay ("Uploads & Logs" stays a search word of its row).
- Bring a key or a secret into this pane: applications are made on Application Access and services connected in Connections (`ui/connections-one-place.md`).
- Change what a switch does to the API.

## Which rows, and what does each say closed?
- Application API: "On", then "HTTPS required" and "team devices may sign in" when those are on; "Off".
- Uploads and logs: "Uploads go to {folder}" or "No upload folder chosen", then "the log is kept 90 days".
- Google reviews: "Shown by the Google Reviews widget" with the teal pill "Connected"; else "Type the Places API key in Connections" with the grey pill "Not connected".
- "Related screens" is not a row: a group label and quiet link buttons under the rows, inside `pgset-integration-links`.

## How are the rows drawn open?
- Application API: the four switches as `pg-switch` rows, each with one line of help in the person's words (what an application can no longer do with it off; what "Team devices" lets a member's phone do); the three under the first are shown while it is on and stay posted. The link "Application Access" at the end.
- Uploads and logs: the folder select and the days field, one under the other, with today's help line.
- Google reviews: a connect row (tile, name, the helper's sentence, pill, "Manage in Connections" or "Connect in Connections"); the helper's old markup redrawn in the look.

## Which steps?
- SI1 (M) The whole pane: rows, lines and pills as pure functions in `includes/fn/integrations_settings_fold.php` with its test (red first), `api.php` through `pg_settings_fold()`, the three rows opened as above.
- SI2 (S) after SI1: close-out. `ui/settings-integrations.md`, the survey's lines corrected, this file deleted.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/ui/connections-one-place.md
