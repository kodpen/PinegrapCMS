---
name: workspace-api-flow-draft-patch
description: A flow's draft through the API (GF6, #14398): boxes sent without a place laid out (ws_flow_draft_place()), POST /workspace/flows/{id}/patch, a proposed flow's frames and leave rules
---

## Where do boxes sent without x and y go?
- `ws_flow_draft_place()` (pure, includes/workspace/flow_draft.php) runs on the boxes of `POST /workspace/flows`, its change `POST /workspace/flows/{id}` (only when `nodes` is sent, in `ws_api_flow_input()`) and a proposed flow (`ws_flow_draft_proposal_input()`).
- None placed, or all at the same x and y (`ws_flow_draft_unplaced()`): laid out in columns from the start, as Tidy up on the canvas does (`ws_flow_tidy()`). Some placed: one without x or y goes after the box it follows (`ws_flow_auto_layout()`). All placed: the graph comes back as sent.
- Before GF6 the API kept every such box at 0, 0 (one pile in the canvas's corner); a proposal laid out only an all-unplaced flow, without columns.

## What does POST /workspace/flows/{id}/patch do?
- Route `workspace.flows.patch`, `workspace:write`, dry run, an MCP tool (a draft never runs). Handler `ws_api_flows_patch()` in includes/workspace/api_flows.php; the changes are made with `ws_flow_patch_apply()`, the patch Pinegrap AI's drafts use (`ws_api_flow_patch_made()`).
- `changes` (at most `WS_FLOW_PATCH_MAX`, 40), in order: add {id, kind, label, settings}, connect {from, to, on, back}, remove {id} or {from, to, on}, set {id, settings, label}, declare {variable: {name, kind, start}} (#15806, `workspace-flows-api-audit.md`). Notes, frames, leave rules and the layout are kept; boxes added are placed after the box they follow.
- A connect with no outcome, or on `next` after a step, takes the box's first outcome before it is compared: the arrow there is replaced, never doubled. A remove on `next` after a step removes the arrow between the two boxes on any outcome (PR #17101; it was refused as no such arrow).
- A change that does not fit: 422 `validation_failed` on `changes`, the text naming `changes[i]`. Access edit as the update (403 otherwise).
- `draft_rev` optional: sent, a save since is 409 `changed_meanwhile`; left out, the patch is saved with the draft_rev it was made on, so a save in between is still a 409, never overwritten.
- Checked with `ws_flow_save_check()`, then `api_dry_run_stop()` (detail: changes, touched, boxes, arrows, problems), then `ws_flow_save()`. A draft save is not announced (`workspace.flow.changed` tells made, published, paused, resumed, deleted), so no new event.
- The flows module with the Workspace off picks it by its id (`automation-flows-api.md`).

## Does a proposed flow keep its frames and leave rules?
- Yes: `ws_flow_draft_proposal_input()` reads frames and leave beside nodes, edges, notes; the snapshot keeps them, and `ws_flow_draft_flow_input()` hands them to the flow its card opens as.

## Tests
- tests/workspace_api_flow_patch_test.php; tests/automation_flows_api_test.php counts the routes.
