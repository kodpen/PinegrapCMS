---
name: bug-hunt-areas-settings-layout
description: Bug hunt of the Site Settings layout (2026-12-01): every pane against the registry, a setting in two places, what a pane shows after a save; the three faults fixed, what read clean
---

## What was the area?
- The owner's question (agent channel message 234): the same setting in two places, a setting under the wrong pane or heading, and what a pane shows after a save (row line and pill, the open row, stale values). Search and folding rows were hunted in #12729; the e-mail save fault was fixed in #12718.

## How was it run?
- On the sandbox (starter dump, Turkish panel, `admin`): each of the 16 panes the administrator sees opened, its rows, lines, pills and field names dumped; every pane saved unchanged with its last row open; in each row the first switch turned with a real click, saved, then turned back.
- A scripted `.click()` on a switch is put back by the dialog's password-manager guard (`settings-modal-autofill-restore.md`): a sweep of saves must click with the mouse (Playwright `page.click`), or every save looks stale.
- Every pane shot at 1440 and 390 px, light and dark (`tools/screenshots/settings_panes.js`).

## What was fixed?
- E-mail › Mailboxes: a save folded the row the operator had open and opened Mailboxes instead. `spot()` noted only the first open row of the form, the hidden E-mail sending tab's. It now notes the open row of each list (`pgSettingsFoldOpenKeys()`), and the pane read back opens each list's own (`tests/settings_fold_tabs_test.php`).
- Updates and maintenance › Scheduled jobs: E-mail Campaigns said "disabled in config.php". Its switch is E-mail › Campaign mail; the note now links that row: "Off under E-mail › Campaign mail" (`pg_maintenance_cron_off_note()`).
- Texts naming a place that moved or was renamed now name it as the dialog does: Scheduled jobs (not Cron Jobs) and its switch Run the jobs with the general job, Operations alerts (not Alerts), SEO › Search engines, Registration and membership, and How long we keep data for the visitor records period (it was Visitor Tracking).
- `tests/settings_place_names_test.php` checks every "Site Settings › <category> › <part>" text against the registry's parts (Workspace categories, migrations and the Design examples screen are not read).

## What read clean?
- Every registry section is drawn in its pane; no field name is drawn in two panes (Download the location database, `geo_db_refresh`, is a button in Languages and Firewall, not a stored setting).
- An unchanged save keeps every row's line, pill and the open row; a changed save redraws the line and pill from the stored value in every pane tried.
- No script error and no Bootstrap 5 class on any pane at either width or theme.

## What was left?
- `includes/fn/sms.php` says "Schedule it under Cron Jobs."; the file is held by open PRs, left for them.
- Accounting › Reminders and notices shows the pill Off while a notice is on (line "No reminder · 1 notice on"): the pill follows the reminder alone, as `ui/settings-accounting.md` writes it.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-maintenance-cron.md
