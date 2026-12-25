---
name: workspace-flows-assist-never-owner
description: Whose record a change counts for in "Do not touch" of the assistant jobs: a change that publishes a page counts as a change of that page, a stock change as its product's (#21127)
---

## Whose is a change?
- A change that publishes a page counts as a change of that page in "Do not touch".
- The rule for every kind: `ws_assist_never_type()` (`assist_areas.php`) answers the tag of the kind in `ws_change_types()`, as a change's id is the id of the record its tag names (the gate reads the record by the same tag). So page_new, page_publish and form_new are their page's, record_new its record's, stock and product_new their product's, variant_set its product group's, task_note and task_file their task's.
- A kind without a tag is a record of its own: comment, redirect, note.
- A page not made yet has the id 0 and is on no list.

## Why not in `ws_assist_item_type()`?
- That one says under which item a job keeps a change and counts it. A page's draft and its publication stay two entries there.

## What watches it?
- `tests/workspace_assist_never_owner_test.php`. Its main test sends every kind and action of the register, on a site with every module (`tests/helpers/change_kinds_all.php`), through a whole job: the proposal by each door (the models' tool, the outside assistants' route, an MCP agent's answer), the gate and the applying, its record on no list and then listed. The comparing function's test alone is not enough.
- A kind added to an area has no owner in the test until somebody writes it. A kind no area names is read only for a job.

Related: docs/memory/workspace/workspace-flows-assist-areas.md, docs/memory/workspace/workspace-flows-assist-page-new.md
