---
name: workspace-flows-assist-site-card
description: Site Settings card "Assistant jobs in flows" (AB11): its rows and posted names, the save, the "Do not touch" drawer and its search, "Stop all", the outside filter of a job's reads, ai_share
---

## Where is it?
- Site Settings › Assistants and agents, last folded row `ws-assist`, section `pgset-ws-assist`; `includes/workspace/assist_site_card.php`, saved in `workspace_assistants.save.php`. Tests: `tests/workspace_assist_site_card_test.php`. The settings: `workspace-flows-assist-site.md`.
- An administrator's card: for another role the fields are disabled, not posted, and "Only an administrator can change this." stands under them.

## What does it hold?
- First row: the switch "Flows may hand jobs to an assistant" (`on`): a folded row hides the card's header, so the drawing's head switch is the body's first line. The row's pill: Off, or "N open" jobs.
- Value rows (`pg-value-row`: name, help line, control at the end, wrapping under the name on a phone): Highest level, Jobs that cannot be undone, Who may build the box, Changes a day, Pinegrap AI token share (%), Content sent to outside assistants, Do not touch, Today (`ws_assist_site_today()`, "3 jobs ran · 11 changes · 41.300 tokens").
- Posted names: `ws_assist_on`, `_ceiling`, `_tier3`, `_builders`, `_changes_day`, `_ai_share`, `_outside`, `ws_assist_outside_areas[]`, with hidden `ws_assist_card` and `ws_assist_outside_card` (a switch or check that is off is not posted). The two lists are in the category's `lists` of `registry.php`, or `pg_settings_refuse_lists()` refuses the save.
- "Chosen areas" shows a check for each ready area (`ws_assist_areas()`); the select's inline `onchange` shows or hides them.

## How is it saved?
- `ws_assist_site_input($post, $stored)` (pure) lays the posted values over the stored ones: a number that is not digits, a choice not offered or a list not posted keeps what is stored; then `ws_assist_site_normalize()`. `ws_assist_site_card_save()` writes only when it differs and logs it.

## How is "Do not touch" edited?
- "Edit" opens the drawer `pgset-ws-assist-never`: each entry a ticked `ws_assist_never[]` ("type:id"; untick to take it off) and the server-search combobox `ws_assist_never_add` over `workspace_assist_find.php` (role 0; `ws_ref_search()` of page, form, product, file; answers `{results:[{id:"type:id", text}]}`). The hidden `ws_assist_never_list` says the drawer came; Save in its foot saves the pane. The drawer prints `pg_fields_script()`, or the combobox stays a plain select.

## What does "Stop all" do?
- `ws_assist_stop_all` (value 1, inline `confirm()`, disabled while no job is open), run after the pane's save: `ws_assist_site_stop_all($by)`. Queued jobs first, then waiting, then running, so an ending job starts no queued one.
- Running: stopped as the card's Stop does. Queued or waiting: `ws_assist_job_end_with_run($job, 'person', $by)` ends it now, outcome `partial`, its box leaving by "Left unfinished". Applied changes and pending proposals stay.

## What is the outside filter?
- An outside assistant is every one but Pinegrap AI (`assistant` other than `ai`). `ws_assist_site_outside_allows($site, $assistant, $area)`: `all` yes, `none` no, `areas` only the chosen ones (a kind in no area: no).
- Applied in `ws_assist_gate()` (answers `off`), `ws_assist_job_readable()`, `ws_assist_job_tools()` (via `ws_assist_site_outside_areas()`) and a list's record brief in `ws_assist_start()`.
- The box's check (`ws_step_assist_check()`, at save and at run) refuses with `ws_assist_site_outside_refusal()`: `none` for any outside assistant, `areas` for a list whose records lie outside the chosen areas.

## Where is ai_share checked?
- `ws_assist_site_ai_spent()`: Pinegrap AI jobs' tokens since midnight against `floor(limit × ai_share / 100)` of `pg_ai_quota()` (pure part `ws_assist_site_ai_share_spent()`). A new job is refused by its failed arrow, a list stops between records (why `tokens`), a failed request counts as tokens spent.
