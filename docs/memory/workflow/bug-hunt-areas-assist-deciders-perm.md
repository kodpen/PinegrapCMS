---
name: bug-hunt-areas-assist-deciders-perm
description: Bug hunt of the assistant box's deciders (assist_deciders.php) and Permissions tab (workspace_flow_assist_perm.js), 2026-12-08: two tab faults fixed, one issue opened, what read clean, what was left
---

## What was looked at?
- `includes/workspace/assist_deciders.php` whole: who decides (`ws_assist_decider_is()`, `ws_assist_decider_may()`), approvals counted from the log, one / all, Apply none (`ws_assist_approval_next()`), a refusal setting the rest aside, the card's buttons and "1 / 2 approvals" (`ws_assist_decide_entries()`), the time's end (`ws_assist_decide_close()`, `ws_assist_close_plan()`), and how `changes.php` and Approve all reach it.
- `assets/js/workspace_flow_assist_perm.js` whole: preset, area levels, May publish, Changes that cannot be undone, Scope / Narrow, Do not touch and its search; against `assist_areas.php` and `flow_assist_box.php`.
- Tests: `tests/workspace_assist_deciders_test.php`, `workspace_assist_areas_test.php`, `workspace_flow_assist_perm_js_test.php` (now also draws the tab in node with a fake kit).

## What was fixed?
- Narrow showed one select per page area (Page information, Page text, New page), each labelled "Pages · only this folder": nobody could tell which area a select narrowed, and narrowing one left the others open. "Pages · only this folder" is now a heading once; each select is labelled with its area, and a Scope folder chip names its area beside the folder.
- Narrow left open while editing stayed open and live after editing ended: its form chips, language chips and folder selects changed the box's scope on a flow nobody was editing. Narrow is now drawn only while editing.

## What became an issue?
- #14407: Approve all on a job decided by chosen people with Everyone approves (or Apply none) says "3 changes applied." in green while each only got one approval and still waits. `ws_assist_decide_all()` (`assist_card.php`, outside this hunt's files) counts a waiting approval of `ws_assist_decide()` as applied.

## What read clean?
- Owner + Go on left to today's routes; the decider rules per kind; one approval per person; Approve not offered twice; a refusal under Apply none setting the job's other pending proposals aside; apply_all only once every pending proposal has its approvals; the time's end applying only what the gate answers `apply` for and below tier 3, closing the rest; the trial refusal still reached through the actor's apply check.
- The tab's preset matching (`presetOf()` against `ws_assist_preset_of()`), levels with a default for a missing area, Do not touch added once and removed by kind and id.

## What was left, and why?
- With Everyone approves, a chosen person who can no longer write in the report channel can never approve, so the proposals wait for the time's end. Who replaces them is a behaviour question, not a fault of the code.
- Under Apply none, apply_all writes the proposals one by one; one that fails after others were written leaves the job partly applied. Making it all-or-nothing needs a transaction across the writers.
- `levelsOf()` keeps any string as an area's level, where the server takes the default for an unknown one; only a hand-edited box can hold one.
