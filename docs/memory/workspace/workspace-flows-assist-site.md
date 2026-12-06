---
name: workspace-flows-assist-site
description: Site settings of the assistant jobs in flows: config_text row ws_assist_settings, its keys and defaults, the reader and writer, jobs off, who may add the box, applied_by_kind 'assist' (step 11.0.315)
---

## Where is it?
- `includes/workspace/assist_site.php` (prefix `ws_assist_site_`), loaded after `flow_assist_box.php`; tests `tests/workspace_assist_site_test.php`. The box: `workspace-flows-assist-box.md`; its jobs: `workspace-flows-assist-jobs.md`.
- Kept as one JSON value in the `config_text` row `ws_assist_settings` (`WS_ASSIST_SITE_ROW`), not a `config` column as the plan first said: `config` takes no new column (`data/config-table-no-varchar.md`; `tests/innodb_test.php` turned red). No row reads as the defaults.

## Which keys, which defaults?
- `on` true; `ceiling` `apply` (`read`, `propose`, `apply`: the highest level a box may give an area); `tier3` false (a change that cannot be undone may be applied at once); `builders` `managers` (managers and designers) or `designers`; `changes_day` 200 (0-10,000); `ai_share` 50 (percent, 0-100); `outside` `all`, `areas` or `none`; `outside_areas` [area keys of `ws_assist_area_rows()`, each once] read while `areas`; `never` [{type, id}], at most 200, each once.
- `ws_assist_site_normalize()` is pure and the only shape: a missing key, a wrong type (`on` 0 is not false) or an unknown choice takes its default; numbers are digits or ints, held in range; an unknown key is dropped.
- `ws_assist_site_settings()` reads once a request; `ws_assist_site_save()` normalizes, writes with `pg_config_text_save()` and replaces what the request holds (`pg_config_text()` caches its read), false when the write fails. The Site Settings card that edits them: `workspace-flows-assist-site-card.md`.

## What do they do now?
- `on` false: `ws_assist_job_start()` ends the box by its `failed` arrow with "Assistant jobs are turned off in Site Settings" and writes no job.
- `builders`: `ws_assist_site_builder_allows($settings, $role)`: role 0-1 always, role 2 while `managers`, role 3 never. `ws_step_assist_form()` gives false (the palette hides the box) and `ws_step_assist_check()` refuses "Only designers may add an assistant's job on this site." at save and at run.
- `ceiling`, `never` and `tier3` are read by the gate (`workspace-flows-assist-areas.md`, `-applies.md`); `changes_day` by `ws_assist_changes_cap()`, across every box (`workspace-flows-assist-limits.md`); `ai_share` and `outside` / `outside_areas` as `workspace-flows-assist-site-card.md` says.

## Which schema?
- Step `upgrade_2026_11_0_ws_assist_applied_kind()`, 11.0.315: `ws_ai_changes.applied_by_kind` widened from what is there with `'assist'` (a change a job writes itself: `workspace-flows-assist-applies.md`), default kept. A fresh install runs the same step. The settings need no schema.
