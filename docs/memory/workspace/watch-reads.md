---
name: watch-reads
description: read_watch, what a flow's assistant job reads of the site's own watchers (alerts, firewall, backups, jobs, sign-ins, integrity, update): who gets it, what it tells, what is not counted
---

## What is it?
- `read_watch {kind, id, days}` of a "Complete with an assistant" job: `includes/workspace/watch_reads.php` (kinds, rights, tool), `watch_figures.php` (the figures). Read only. For the Site keeper's watch duties.
- Kinds: `site_alerts`, `firewall_counts`, `backup_state`, `missing_pages`, `scheduled_jobs`; `sign_in_counts`, `file_integrity`, `update_state` (`keeper-security-duty.md`); `orders_waiting` (`watch-orders-waiting.md`). Each answers with counts, a state, the site's own verdict and record ids; `days` 1 to 30, 1 when left out.

## Which job is given it?
- Only one whose box names the kinds in `reads` (`ws_step_assist_normalize()`, `ws_watch_named()`); a box that names none keeps no such key and has no such tool, so a flow made before is as it was. The box's screen does not show the key.
- Pinegrap AI and the model assistants (`ws_watch_offered()`). Claude, an application agent and an MCP agent get none: no Site API route and no MCP tool exists for these (`api/api-settings-no-endpoint.md`).
- The person the flow runs for: role < 3, the rule of the screens behind the kinds (`ws_watch_open_to()`); a shop alert also by `pg_ops_alert_visible()`. The assistant's application: `system:read`, for `missing_pages` `seo:read`, for `sign_in_counts` `site_log:read`, for `orders_waiting` `orders:read`.
- The keeper's plan is offered the kinds under `reads` by `ws_watch_labels()` (`ws_keeper_lists()`), holds them by the same right (`ws_keeper_holder()`) and hands them to the box (`ws_keeper_duty_box()`).
- In the map of readings it is `own:watch`: in no area of the Permissions tab (`workspace-flows-assist-reading.md`).

## What do the lists leave out?
- An alert's text, a missing page's address and referrer, a job's error: only when ONE record is opened by its id, on one line, e-mail and IP addresses taken out, 300 characters (`ws_watch_text()`).
- Any call with an id marks the job as one that knows words from outside (`ws_outside_words_tool()`, `job-outside-words-mark.md`); the lists do not.
- Never told: an IP address, a browser, a refused request, the backups' file names, the text of `contacts_hot` (it names people).

## What does the site not count?
- "not counted on this site" stands in the answer for: a verdict on the firewall's counts (state is its mode), requests to missing pages in a period (`hit_count` runs from `first_seen`), a job's failed runs (`cron_runs` keeps the last finish alone).
- An alert whose code has no `holds` reads "sent": the site cannot tell whether it still holds.

## Do the assistant and the panel agree?
- Same functions: `pg_ops_alert_recent()` (now with `id`), `pg_ops_alert_facts()` (System Status reads it too), `pg_backup_age_state()`, `pg_system_status_backup_reading()`, `pg_system_status_cron_state()`, `pg_waf_log_list_request_actions()`, `pg_not_found_log_answers()`.
- `read_report`'s `not_found` still lists the addresses, as people use it; a keeper's plan names `missing_pages` instead.

## What does an outside agent read of them?
- With its own application: alerts, the last backup and the jobs by `GET /system/status` (`system:read`), missing pages by `GET /seo/not-found` (`seo:read`, addresses included), the firewall's mode by `GET /meta`.
- Not the firewall's counts. Architect (2026-12-27): no route, scope or MCP tool for them. Nor the three security kinds.

## What is not there yet?
- The mark holds back publishing and texts for visitors (`job-outside-words-mark.md`); the keeper's own rule for a marked run comes with its gate. No real model was asked about an address that gives orders.
- `reads` is not drawn on the flow screen, but stays through a save there (`graphOf()`). So the keeper's flows are kept off that screen.

Tests: `tests/workspace_watch_reads_test.php`, `workspace_assist_reading_test.php`, `workspace_outside_words_test.php`.
