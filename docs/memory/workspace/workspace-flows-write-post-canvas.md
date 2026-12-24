---
name: workspace-flows-write-post-canvas
description: The flow box "Write a post" on the canvas (palette, form, problems, Try, catalogues) and its switch "Publish without asking", which no assistant or connection turns on or off
---

## When is the box offered?
- Palette group Assistant, quick setup group System: while Pinegrap AI is ready and there is a place the person may write in (`FL.steps.posts`, from `ws_step_post_box_form()`; the API's twin is `ws_flow_choice_kinds()`). Not for role-3 members, whose palette holds only their own kinds.
- The kind stands in `ws_flow_kind_catalogue()` for everybody. Its hint: a post on the site is this box, then Post a message with `{{node.ID.link}}`, never the article itself.

## What does the form hold? (workspace_flow.js, `postBoxFields()`)
- Where, What about (takes values), Publish without asking, Hours to wait for the answer (`aiHoursField()`, shared with Ask Pinegrap AI). The site's one place is chosen on a new box; no place, or a place gone: `workspace-flows-write-post-no-place.md`. The box's line names the place, and "live at once" with the switch on.
- Under the switch stands what On does ("live at once, read by nobody first"): a help over 44 characters shows only its first sentence.

## What does the canvas say when something is missing?
- `ws_step_post_box_draft_problems()`: a problem on the box as the flow opens and is saved: Pinegrap AI not set up, its key or the owner without the right, no place, several and none chosen, no right to publish there. Asked with the rights of the flow's owner. Before, only publishing said it.
- Publish on with no place chosen is the graph check's own sentence and is not said twice.

## Who may turn "Publish without asking" on or off?
- A person: on the canvas, or over the API from their own team devices session (`ws_api_flow_by_person()`). Why: such a post is read by nobody first, so the order is a person's (`workflow/decisions-made-product-310.md`).
- `ws_step_post_box_switch_kept($graph, $before)` puts each switch back as the draft before had it on the same box id; a new box is off. Used by propose_flow and "Describe it to AI" (`ws_flow_ai_graph()`), a proposed flow and its opening, POST /workspace/flows, its change, and a version brought back.
- A patch (`ws_flow_patch_apply()`, last argument true only for a person) drops `publish` from its changes; nothing but the switch is refused. A box removed and added again under its id is new: off.
- Never silent: a card and the strip under a described flow say that the post is a draft and where the switch is, or that it stays on (`ws_step_post_box_draft_notes()`); an API answer and a dry run carry a warning `publish_kept`.
- A new road by which an assistant writes a draft must call it too; `tests/workspace_flow_post_switch_test.php` lists the roads.

Tests: `tests/workspace_flow_post_box_test.php`, `tests/workspace_flow_post_switch_test.php`.

Related: docs/memory/workspace/workspace-flows-write-post-box.md, docs/memory/workspace/workspace-flows-write-post-no-place.md
