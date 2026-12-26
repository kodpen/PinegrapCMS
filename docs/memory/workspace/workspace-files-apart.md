---
name: workspace-files-apart
description: 41 files of the Workspace that bootstrap.php does not load (mail settings, calendars, flow templates, typed commands, table import …): how a caller gets one, which files stay in and why, what it saved
---

## Which files does bootstrap.php leave to their callers?
- Mail: `mail_settings` (brings `mail_add`), `mail_rules`, `mail_drafts_screen`, `mail_pane`.
- Calendars and Today: `calendar`, `calendar_feed`, `calendar_sync`, `my_calendar`, `site_calendars`, `personal_ical` (brings `ical_zone`), `personal_plan_contact`, `roadmap_templates`, `meetings`, `home`, `briefing`.
- Flows: `flow_templates`, `flow_quick`, `flow_catalogue`, `wtable_flow`, `scheduled_convert`, `assist_trial`, `channel_board_rules`.
- Commands and search: `commands` (brings `command_registry`, `person_status_command`), `app_commands`, `palette`, `bulk_sources`.
- Tables: `wtable_import`, `wtable_choices` (brings `wtable_retype_flows`, `wtable_retype_widgets`).
- Others: `customer_history`, `conversation_timeline`, `channel_activity`, `channel_activity_repo`, `github_links`, `agents_settings`, `agent_door_guide`.
- The list as code: `tests/workspace_files_apart_load_test.php`. The assistant's files are apart too: `workspace-assistant-load.md`.

## How does a caller get one?
- `require_once(PG_FUNCTIONS_DIR . '/includes/workspace/<file>.php');` before the line that names it, in its own branch or its own `case`; a loop's load stands before the loop. Never at the top of a file `bootstrap.php` or `api.php` loads: there it is in every request again.
- Never `function_exists()`: it answers no while the file is only not loaded, and the check, the row or the refusal is left out in silence. The guards of these files were taken away with their load.
- `ws_fold()` is in `commands.php`: a file that folds a text requires it.
- A caller outside the module loads `bootstrap.php` first, then the file.

## Which files stay in bootstrap.php though few call them?
- The rows of every route are built for each Site API call, so a file whose constant or list a row reads stays: `flow_draft`, `flow_templates_saved`, `flow_records_find`, `wtable_retype`, `wtable_starters`.
- The route files `api_*.php`: 43 of 64 hold a function that gives their rows beside their handlers. Only about 2.4 MB (`api_resources`, `api_flows`, `api_threads` …) could go without moving code.

## A test says "undefined function" or "Cannot redeclare"?
- A test that calls one of these functions requires its file at the top: run alone it has only what `bootstrap.php` loads. A process of its own needs the line in its script.
- A stand-in (`function ws_fold(…)`) meets the real file now: `pg_test_stand_in_files()` (`tests/helpers/stand_in_files.php`) loads the named file once as empty before it.

## What did it save?
- At CI's path, no OPcache, MB of peak, before and after (2026-12-26, #21817): a Site API call 143.25 → 136.80 on PHP 7.1, 135.50 → 129.63 on 8.6, its ceiling 144 → 139. A visitor's page, a panel screen and the general job with nothing due: the same as before.

## What could go next?
- By megabytes for each place that would need a load: the new-page, new-form and new-record jobs (`assist_page_new`, `assist_form_new`, `assist_record_new`, `assist_diff`) 0.6 for 25 places; the flow boxes `flow_record_get`, `flow_trial`, `flow_contact_group`, `flow_mail_campaign`, `flow_sms_box`, `flow_whatsapp_box`, `flow_mail_person` 0.6 for about 30; `bulk`, `bulk_work`, `bulk_pictures`, `ai_product_pictures`, `task_whole` 0.9 for 54.

Related: docs/memory/workspace/workspace-parts.md, docs/memory/api/api-route-files-load.md, docs/memory/platform/request-memory-limit.md
