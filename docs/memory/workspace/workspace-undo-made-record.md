---
name: workspace-undo-made-record
description: Undo of a record an agent or an assistant's job made (agent_undo_made.php, #22293): which new records go back, what holds one, a page changed since, the order of "Undo this run"
---

## Which new records can be undone?
- A `create` of a kind with `delete` in its catalogue actions, at tier 2. `ws_agent_undo_reverse()` compares the fields that name a column and passes over those that name none (`page_new` has none that does), so the undo may be a `delete` with no fields.
- `ws_agent_undo_kept_whole()` lists the kinds that answer as before, no Undo once a field names no column: `file` (a saved canvas: `agent-canvas-save.md`) and `task` (its steps are taken back from what the change kept, `task_whole.php`; a row that kept nothing is not).
- #22293 opened `page_new`, `menu_item` and `folder`: none of their new records could be undone before, as one field names no column (`menu_id`, `parent_id`, every field of a page).
- Money, stock and what writes to people are tier 3: no Undo, whatever the fields name.

## What holds a new record?
- "The record changed after this change, so it cannot be undone.": `ws_agent_undo_touched()` for the kinds deleted for good (contact, calendar event, own plan, menu item, folder), `ws_agent_undo_page_changed()` for a new page.
- `ws_agent_undo_made_held()`: a menu item with items under it (its delete takes the branch), a new page a menu links to. A page on the site and one in the Recycle Bin are refused by `ws_assist_pn_check()`; a folder with something in it by its own delete.

## When was a new page changed since?
- When it was written at a moment the job does not explain: `page.page_timestamp`, `page_revisions.created_at` and the page's `audit_log` lines, later than the change's `decided_at` + 10 s.
- Explained: the moments the same job's own changes of that page were applied and undone. Taking a page off the site stamps `page_timestamp`, so the stamp alone would refuse every published page; the revision still tells a person's save made before that.

## In which order does "Undo this run" go?
- Newest first, and a record's creation after every other change of that record, whatever `decided_at` says (`ws_agent_undo_order()`): a new page's publishing is applied inside the page's own write, so it can carry the older second. Records are told apart by table and id, as `page_new` and `page_publish` are two kinds of one page.

Related: docs/memory/workspace/agent-risk-tiers.md, docs/memory/workspace/workspace-flows-assist-applies.md, docs/memory/workspace/workspace-flows-assist-page-new.md
