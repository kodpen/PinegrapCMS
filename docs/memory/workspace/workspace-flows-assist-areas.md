---
name: workspace-flows-assist-areas
description: The Permissions tab of the assistant box: areas and levels, presets, Scope narrowing, Do not touch, and the gate's five lines (assist_areas.php)
---

## Where is it?
- `includes/workspace/assist_areas.php` (prefix `ws_assist_`), tests `tests/workspace_assist_areas_test.php`. The tab: `assets/js/workspace_flow_assist_perm.js` (`window.PGWsFlowAssistPerm`, in `workspace_flow.min.js` after `workspace_flow.js`); CSS in `backend_ws_assist.src.css`. Gate use: `workspace-flows-assist-jobs.md`.

## Which areas, which levels?
- `ws_assist_area_rows()`: twelve areas in the tab's order, each with kinds of `ws_change_types()` and the actions a job may propose, `ready`, `narrow` (`forms`, `folder`, `languages`, ''). Ready: `page_info` (page update), `records` (form update), `files` (file update, create), `products` (product, stock, offer update; product_group update/add/remove; variant_set read only), `workspace` (task update, task_note and note create, calendar_event update/create). No new product yet.
- Also ready: `translations` (`workspace-flows-assist-translations.md`), `page_text` and `review_dates` (`workspace-flows-assist-page-text.md`), `comments` and `redirects` (`workspace-flows-assist-upkeep.md`).
- A deletion only with the box's `tier3` on, where the catalogue has one.
- Levels `off`, `read`, `propose`, `apply`; the tab offers all four, Off, Reads, Proposes, Applies (`ws_assist_levels_offered()`). Applying and tier 3: `workspace-flows-assist-applies.md`.
- `ws_assist_area_of($type, $action)`: for `read` the area holding the kind, else the area listing that action; '' for none.

## What do presets do?
- "Reads only", "Content editor" (page areas, records, translations, comments propose; the rest read), "Full access" (every area at the highest offered level, no more than the site's `ceiling`). `ws_assist_preset_of()` compares the ready areas only; no match is "Custom", shown, never chosen.
- The canvas meta and the job record's "Job started" line name the preset (`preset` value of the `started` log line; a job begun before shows "mode: Proposes").

## How is it kept?
- `ws_step_assist_normalize()` keys `areas` (every area, a missing or unknown level takes its default), `scope`, `never`, `tier3` (true only, default false). A box saved before has page_info, page_text, records, translations and comments at propose, the rest read: it reads as "Content editor".
- `scope`: `records` {forms: custom form page ids, ≤50}, a page area {folder}, `translations` {languages}; nothing chosen, no key. The tab sets them in Narrow: form chips from the list's form sources, the folder from `ws_assist_folders_offered()` (the Pages list's folder choices for the person).
- `never` [{type, id, label}] ≤50, added by searching `ws_ref_search` over page, form, product, file. The site's list (`ws_assist_site_settings()['never']`) shows as chips marked "site", not removable here.

## In which order does the gate decide?
- `ws_assist_gate_answer($facts)`, pure, each line only lowers: 1 actor cannot read: off, cannot change: read; 2 in "Do not touch" (site's or box's; a stock change is its product's): read; 3 the kind's area off: off, the action's area level (a kind or action in no ready area: read).
- Then: 4 outside the narrowing (`ws_assist_scope_reaches()`: a record's form, a page's folder or one below it, every language a translation writes): read; 5 the site's `ceiling`; 6 tier 3: read unless the box's `tier3`, propose unless the site's too; 8 outside the box's hours: propose (`workspace-flows-assist-limits.md`).
- `ws_assist_gate_table()` and `ws_assist_gate_level()` are gone.

## What else does it change?
- Tools: `ws_assist_job_tools()` gives `propose_change` the kinds and actions of `ws_assist_proposable()` (none: no proposing tool) and leaves off-area kinds out of read and search; the shared search filters by `ws_assist_job_readable()`.
- `ws_step_assist_check()` refuses a list whose source's area is off: "The records it goes through are in an area turned off on the Permissions tab."
- Ready too: `form_new` (`workspace-flows-assist-form-new.md`).
