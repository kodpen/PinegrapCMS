---
name: flow-drafts-hunt
description: Bug hunt of Workspace flow drafts (proposal card, card picture and canvas, opening, API patch, Pinegrap AI drafts; PR #17101): what was fixed, what read clean, what was left
---

## What did the hunt fix? (PR #17101)
- A flow Pinegrap AI drafted lost its variables on the card: `ws_flow_ai_propose()` proposed name, boxes and arrows only. Now `ws_flow_ai_proposal_change()` carries the variables too.
- A patch's connect sent with no outcome, or on `next` after a step, laid a second arrow over the one there (`ws_flow_patch_apply()` compared before the outcome was filled in). Now it takes the box's first outcome first.
- A patch's remove on `next` after a step was refused ("there is no arrow"): the arrow is stored on the box's own outcome. Now it is read as a connect reads it.

## What read clean?
- Opening: `ws_flow_draft_open()` under `GET_LOCK` per card, `ws_flow_draft_open_held()` reads the row anew; only `requested_by`, pending, `ws_can_schedule()` and `ws_can_post_channel()`; scheduled cards through `ws_scheduled_draft_flow_open()` with the same checks.
- The card: `ws_flow_draft_change_entry()` shows name, boxes and notes only to the asker while pending; `ws_flow_draft_card_source()` asks the same rights, a pending patch `edit`, an opened card `view` with `ws_flow_graph_present()` masking.
- Proposal shape (`ws_flow_draft_proposal_input()`), home check, `ws_flow_save_check()`; `ws_flow_ai_node()` refuses an unknown kind or setting; `ws_flow_ai_graph()` caps boxes at `WS_FLOW_MAX_NODES`; a patch's connect refuses an arrow to a missing box; a removed box takes its arrows.
- `ws_flow_auto_layout()` ends on a loop (rounds capped by the box count) and places no box on another; `ws_flow_card_graph()` and `ws_flow_card_view()` on an empty graph.

## What was left?
- A loop sent without `back` (a problem the graph check names) is laid out with every box of the loop and after it in the last column, as the longest way in is capped; not fixed, the flow cannot be published so.
