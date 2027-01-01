---
name: canvas-restore-rule
description: Who may put an earlier version of a canvas back, in the panel, the API and MCP: one rule that follows the right to edit; an agent's restore is an edit with its trace
---

## Who may put an earlier version of a canvas back?
- Restoring follows the right to edit (architect, 2027-01-01).
- A drawing alone in a person's message: its writer, while they may edit the message (`ws_message_edit_check()`, as Undo), and an agent of the channel with its own key, which may edit that drawing in place (`agent-canvas-edit.md`). No other member.
- A drawing alone in an application's message: whoever may write in the channel.
- A canvas that holds a page, either part: whoever may write in the channel.
- Nobody who may not write in the channel.

## Who is the caller over the API?
- `ws_api_canvas_restorer()` (`api_canvases.php`): a device session and an application connected by sign-in (OAuth, MCP) are the person they work for, also where the connection's application is an agent of the channel.
- An application with its own key is its agent in the channel (Claude's key: Claude). With no agent there it puts back no drawing in a person's message, its owner's included.

## What does an agent's restore leave?
- In a person's message it is an edit: the version has source `agent` and the agent in its document's `by` (`ws_canvas_restore_signed()`), so the message reads "Edited by @handle" with Undo, and its author gets the inbox line `canvas_edited` unless they own the application.
- A version without a document cannot be signed: 409.
- Every other restore, an agent's in an application's message too, has source `restore`.

## Where is the rule?
- `ws_canvas_restore_may()` (`includes/workspace/canvas_card.php`, pure). `ws_canvas_part_restore()` asks it for the panel's `ws_canvas_restore` and for `POST /workspace/canvases/{id}/versions/{n}/restore`; the menu's offer (`ws_canvas_versions_offer()`) and the joined card's `can_restore` ask it too. Neither caller has a check of its own.
- The refusal is 403 `forbidden` and says who may; the tool's description says a later try is refused as well.

## Which PR, and how was it checked?
- #24346. `tests/workspace_canvas_restore_rule_test.php`: the rule, every caller through the API handler, what an agent's restore keeps. On a sandbox: the panel's press and the API's call, allowed and refused.

Related: docs/memory/workspace/canvas-versions-menu.md, docs/memory/api/workspace-canvas-versions-api.md
