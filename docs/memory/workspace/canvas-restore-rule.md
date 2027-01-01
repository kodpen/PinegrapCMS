---
name: canvas-restore-rule
description: Who may put an earlier version of a canvas back, in the panel, the API and MCP: each part, drawing or page, follows its own edit right; an agent's restore of a drawing is an edit with its trace
---

## Who may put an earlier version of a canvas back?
- Each part keeps its own versions, so each follows its own edit right, whatever stands beside it (architect, 2027-01-01).
- The drawing in a person's message: its writer, while they may edit the message (`ws_message_edit_check()`, as Undo), and an agent of the channel with its own key, which may edit that drawing in place (`agent-canvas-edit.md`). No other member.
- The page in a person's message: whoever may change that page. In the panel and on a person's own device that is whoever may write in the channel, as Undo of a page (`ws_page_undo()`, the panel's one change of a page); over the API an agent of the channel, and an application connected by sign-in on its person's own page (`ws_api_canvas_changer()`).
- Either part in an application's message: whoever may write in the channel.
- Nobody who may not write in the channel.

## Who is the caller over the API?
- `ws_api_canvas_restorer()` (`api_canvases.php`): a device session and an application connected by sign-in (OAuth, MCP) are the person they work for. For the drawing that holds also where the connection's application is an agent of the channel; the page such a connection puts back as that agent, as it edits one.
- An application with its own key is its agent in the channel (Claude's key: Claude). With no agent there it puts back neither part in a person's message, its owner's included.

## What does an agent's restore leave?
- In a person's message it is an edit: the version has source `agent` and the agent in its document's `by` (`ws_canvas_restore_signed()`), so the message reads "Edited by @handle" with Undo, and its author gets the inbox line `canvas_edited` unless they own the application. The card of a canvas with two parts shows no such line for its drawing: the agent stands in Versions alone.
- A version without a document cannot be signed: 409.
- Every other restore, an agent's of a page or in an application's message too, has source `restore`.

## Where is the rule?
- `ws_canvas_restore_may()` (`includes/workspace/canvas_card.php`, pure), asked for one part.
- `ws_canvas_part_restore()` asks it for the panel's `ws_canvas_restore` and for `POST /workspace/canvases/{id}/versions/{n}/restore`.
- The menu's offer (`ws_canvas_versions_offer()`) and the joined card's `can_restore` ask it through `ws_canvas_restore_parts()`, which answers {drawing, page}; the drawer shows the button by the version's part, and the other part's versions stay listed. Neither caller has a check of its own.
- The refusal is 403 `forbidden` and says who may; the tool's description says a later try is refused as well.

## Which PR, and how was it checked?
- #24346, by part since #24366. `tests/workspace_canvas_restore_rule_test.php`: the rule, every caller, canvas and part through the API handler and the panel's writer, what an agent's restore keeps. On a sandbox: the panel's press and the API's call, allowed and refused.

Related: docs/memory/workspace/canvas-versions-menu.md, docs/memory/api/workspace-canvas-versions-api.md
