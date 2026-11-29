---
name: bug-hunt-areas-flow-loops-templates
description: Bug hunt of the flow loops, templates, saved templates and anchors (bug-hunt-areas-13.md, 2026-11-29): what was read, the two faults fixed, what was found clean
---

## What was the area, and what was read?
- `flow-loops-templates` of `bug-hunt-areas-13.md`: `includes/workspace/flow_loops.php`, `flow_templates.php` (setup, answers, apply, table reach; the built-in specs skimmed), `flow_templates_saved.php`, `flow_anchors.php`, and their tests.

## What was fixed?
- A saved template whose flow had a Web check before a Webhook (an uptime check posting to a Slack hook) asked the check's address and never the hook's, dropped as a secret: the flow made from it kept an empty hook address that Publish refused. Now a dropped hook address is the `url` setting and the check keeps its own (`workspace/workspace-flows-template-saved.md`).
- A For each box over a table's list cell with no item failed the run with "not a list": an empty cell gives ''. An empty value read without a path is now a list of no items; no value (null) still fails (`workspace/workspace-flows-for-each.md`).

## What was found clean?
- Loops: the body, End box and arrow checks (back arrows are refused as cycles), the per-item walk, pass values, value boxes in a body, the side-effect cap, the End box's list and its 16 KB cut.
- Anchors: sync, pause and cancel, the start key against a double start, the re-checks of a row, mention and member start, Run now's token and refusals.
- Templates: answers per type, table reach, the cleared row settings on a new table, saved-template rights, the 200 cap, the key never a built-in one.
- Box ids that are digits would break the loop lookups (PHP makes them integer keys), but the graph check refuses such ids (`bad_id`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-13.md
