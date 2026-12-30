---
name: workspace-undo-made-record
description: Undo of a new page an agent or a job made at once (page_new, #22293, PR #22294): its publishing taken back first, a page a person published, the order of "Undo this run"
---

## Why had a new page no Undo?
- `ws_agent_undo_reverse()` answers null at the first field that names no column, as there is nothing to compare; none of a new page's fields names one. "Undo this run" also went by the decision's time alone, and the page's publishing, applied inside the page's own write, can carry the older second: the page was then still on the site and refused.

## Which new records go back now?
- `ws_agent_undo_compares_nothing()`: a kind with `delete` none of whose fields names a column is undone as a `delete` with no fields, under its own check. `page_new` is the only such kind of the catalogue.
- A record of a collection (`record_new`) goes back by `delete` while it is a draft that still reads as it was written. "Undo this run" takes the article off the site; a draft that was written to since (its publication, and taking that back, are such writes) stays, which it says with where to delete it. Such a draft has no Undo of its own (`ws_agent_undo_draft_stays()`).
- A kind with only some columnless fields stays without an Undo on what it made: `menu_item` (`menu_id`), `folder` (`parent_id`), `file` of a canvas (`agent-canvas-save.md`). A new task, note or calendar event goes by a rule of its own: `undo-new-task-note-event.md`.

## How is a published new page undone?
- First off the site, then to the Recycle Bin. `ws_agent_change_undo()` calls `ws_assist_pn_undo_publishing()`, which undoes each `page_publish` of that page the same proposal or job applied at once, as its own card's Undo does; both cards then read "Undone".
- No half undo for a known reason: a site with no Recycle Bin, or a page an experiment holds, is refused before the page leaves the site.
- A page a person put on the site is not taken off it: "This page is on the site now, so it is not taken back from here." (`ws_assist_pn_check()`).
- The cards do not offer an Undo that would be refused so: `ws_assist_pn_undo_held()` leaves the button off for a page a person put on the site or into the Recycle Bin since, and the reason stands under the change (`chosen` of `ws_changes_map()`). "Undo this run" counts without it. Before (#22851) the button stood there for 7 days and only refused.
- A page edited since is not refused: the bin keeps the edit, as for the other kinds with a bin (`agent-tiers-hunt.md`).

## In which order does "Undo this run" go?
- Newest first, the records the run made last (`ORDER BY (action = 'create'), decided_at DESC, id DESC` in `ws_assist_undo_run()`), so a page's publishing goes before the page and both are counted.

Related: docs/memory/workspace/agent-risk-tiers.md, docs/memory/workspace/workspace-flows-assist-applies.md, docs/memory/workspace/workspace-flows-assist-page-new.md
