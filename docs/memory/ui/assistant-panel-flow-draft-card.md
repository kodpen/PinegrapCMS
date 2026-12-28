---
name: assistant-panel-flow-draft-card
description: A flow draft's card under an answer of the panel's Assistant: Open as a flow, Dismiss, the opened line with Open the flow (#17206)
module: assistant_panel
---

## What does a flow draft's card show?
- A flow draft is a `ws_ai_changes` row (`propose_flow`, or a scheduled action drafted from a sentence), never applied. While it waits for its person (the entry's `draft`, so `can_open` in `ws_talk_change_card()`): "Open as a flow" (fill) and "Dismiss" (ghost), the Flows icon.
- Its rows: the amounts it sets with their currency and what was converted (`workspace/assistant-draft-card-amounts.md`), then how it starts and its boxes, folded past the sixth; its notes are the quiet line under them.
- Opened: "Opened as a flow by Zehra · 15:24", an arrow that opens the card to read, and "Open the flow", the link to `workspace_flows.php?flow=` (`ws_talk_flow_url()`).

## What does Open as a flow do?
- `assistant_talk_decide` with `decision=open`: `ws_talk_decide()` refuses a change not proposed in the person's own talk, then runs the Workspace's own `ws_flow_from_draft` (`ws_flow_draft_open()`) through `ws_handle_action()` (`ws_talk_decide_actions()`). The answer adds `flow_url`, `flow_id`, `notes` and `left`.
- Without `left` the page goes to the new draft flow's editor, where the strip lists the draft's notes; on the Flows screen the canvas opens it in place (`workspace/workspace-flow-ai-start.md`). A drafted scheduled action whose leftovers (`left`) must be read first stays on the card with them listed under the opened line.

## Why?
- Before (#17206) the card had only "Decide it in the Workspace." and no button. The Flows screen lists no draft until it is opened, and the Workspace draws the talk with the same card script, so the draft could not be opened anywhere.

## Tests?
- `tests/assistant_panel_cards_test.php` (`test_assistant_cards_flow_draft`).

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/workspace/workspace-scheduled-draft-ai.md
