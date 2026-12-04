---
name: flows-assist-box-steps-3
description: Plan flows-assist-box, steps AB7 (schema and the site settings' reader) and AB8 (Permissions tab: areas, presets, narrowing, "Do not touch", the gate fed from it)
---

## What does AB7 build?
- No screen. Read first: the `release/` README, `workspace/agent-risk-tiers.md`.
- A migration step of the open version with the idempotent helpers, as `upgrade_2026_11_0_ws_agent_undo()` widens `status`: column `config.ws_assist_settings` TEXT NULL; `ws_ai_changes.applied_by_kind` gets the value `assist` beside `user` and `app`. The fresh install's schema the same. Rerun twice on a dev database. The PR body names the `[SCHEME]` item.
- `includes/workspace/assist_site.php`: `ws_assist_site_settings()` decodes the column through a pure normalize function, `ws_assist_site_save()` writes it. Defaults: `on` true, `ceiling` `apply`, `tier3` false, `builders` `managers` (managers and designers; `designers` is the other value), `changes_day` 200, `ai_share` 50, `outside` `all` (`all`, `areas`, `none`), `never` [].
- `on` false: the box ends its run "Assistant jobs are turned off in Site Settings" by its `failed` arrow and starts no job. `builders`: the flow editor offers and saves the box only for them; a role-3 user never.
- Tests: the normalize function (missing keys, wrong types, unknown values).

## What does AB8 build?
- Pictures: `permissions`, `scope`. Read first: `flows-assist-box-areas.md`, `flows-assist-box-screens.md`, `workspace/workspace-flows-assist-jobs.md` (the gate).
- `includes/workspace/assist_areas.php`: `ws_assist_areas()`, `ws_assist_area_of($type, $action)`, the presets. Ready with this step: `page_info`, `records`, `files`, `products`, `workspace`.
- A tab "Permissions" in the box's side panel between "Job" and "Outputs". Head "Preset" with the segmented choice "Reads only", "Content editor", "Full", "Custom". Under it a row for each ready area: its label, its help line, a segmented choice "Off", "Reads", "Proposes". The column "Applies" and the two switches of the picture come with AB9 and AB26: not drawn, no empty place kept.
- "Scope": a narrowed area shows what it is narrowed to as chips; "Narrow" opens the picture `scope`: "Blog and collection records · only these forms" (a list with checks), "Pages · only this folder" (the panel's folder picker). The note "An area that is not narrowed covers every record the person can reach."
- "Do not touch": chips of the box's own records with ×, an add row that searches pages, forms and records by name; the site's entries (AB7's `never`) as chips marked "site" that cannot be removed. The note "A record of the list is read but never changed at any level."
- Keys `areas`, `scope`, `never` in `ws_step_assist_normalize()` with the defaults of `-areas.md`.
- The gate decides by lines one to five of `-areas.md`; `ws_assist_gate_table()` goes. `propose_change` takes every kind and action of a ready area the catalogue knows, deletion excepted (AB9). `search_records` and `read_record` give nothing of an area that is `off`; the list's sources of an `off` area are refused by the box's check.
- The box's meta on the canvas and the job record's first line name the preset in place of "Proposes".
- Tests: the area of a kind; each gate line lowering the answer; a box without `areas`; narrowing; "Do not touch". Sandbox: a job that proposes a product change and is refused on a record of the list.
