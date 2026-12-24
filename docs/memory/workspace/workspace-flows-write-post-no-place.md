---
name: workspace-flows-write-post-no-place
description: What the flow box "Write a post" says when its "Where" list is empty or its place is gone: the reason, the way out, the first line of a draft's note
---

## What does "Where" draw while there is no place for posts?
- No select but one sentence, the one the Problems list gives for the same case. `ws_step_post_box_empty()` (`flow_post_box.php`) reads what `ws_ai_posts_all_homes()` found and is the only place that words it; `ws_step_post_box_home()` (publishing, a run, the problems) takes its text.
- `setup`: Pinegrap AI is not set up. `app`: its application lacks `forms:write`. `person`: the account lacks the right to submitted forms. `text`: the only places have no field for a post's text. `place`: the site keeps no posts.
- Symptom before (#19690): an empty select, and the reason only on the toolbar's Problems list. A person without the right read that the site has no place for posts.

## Which way out stands under it?
- `setup` and `app`: Site Settings > Assistants and agents, for a person who may open that category (`pg_settings_may_open()`). `place` and `text`: the Page Design Studio, for roles 0 to 2. `person`: none, an administrator gives the right. Each sentence says who does it, so a reader without the button knows whom to ask. The link opens in a new tab: the canvas may hold unsaved changes.
- The list is asked with the rights of whoever looks at the canvas, the problems with those of the flow's owner.

## What of a place that is gone?
- Deleted, or a form no public page shows any more: the box keeps it as `#id` in the select, with the sentence that it is gone under it, until another is chosen. While the list is empty the value is kept too, without a select.
- The site's blog form stays a place without a public page (a draft may wait there); the field then says that a post cannot go live there.
- A place without a field for a post's text is no choice in the list, and is not counted when none is chosen: with one other place the box takes that one.

## What does a draft say?
- A flow an assistant drafts (`ws_flow_draft_proposal_row()`, a patch, "Describe it to AI") that holds the box while the list is empty has the sentence as the first of its notes (`ws_step_post_box_empty_notes()`, called by `ws_flow_empty_notes()`), read with the asker's rights.

## Which other boxes say why their list is empty?
- WhatsApp (not set up, or no template), the labels, and every list of `workspace-flows-box-lists.md`: a table, a contact group, a list page, a kind of record, an agent, an MCP server and a scheduled action.

Tests: `tests/workspace_flow_post_box_test.php`.

Related: docs/memory/workspace/workspace-flows-box-lists.md, docs/memory/workspace/workspace-flows-write-post-canvas.md, docs/memory/workspace/workspace-flows-write-post-box.md
