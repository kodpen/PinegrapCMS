---
name: assistant-panel-cards-bulk-mcp
description: A bulk change's and an MCP call's card in a talk with an assistant (the panel's column): Apply asked first with the number of records, the slices carried on, the account line
module: assistant_panel
---

## Can a bulk change or an MCP call be decided in a talk?
- Yes, on its own card, with "Apply" and "Dismiss" (#17227; before, the card said "Decide it in the Workspace." and had no button, which led nowhere).
- From a talk both run the channel's own `ws_change_apply()` path through `ws_talk_decide()`: only the asker applies, with their own rights (a bulk change) or their own account (an MCP call), and the same locked decision line is written. Neither has Undo, in a channel or a talk, but a bulk change of e-mail conversations (`workspace/pinegrap-ai-mail-state.md`).
- "Apply all" never takes them: `ws_talk_change_card()` marks both `alone`. An MCP call has no Compare; a bulk change's lists its rows (`assistant-panel-cards-rows.md`).

## What does a bulk change's card show?
- Its title names the rule and how many ("Bulk change · Product: Price: raise by 10% on 42 records"), then its first rows (a few of its records, before → after) and "N more" counting the records it reaches.
- Apply first asks with the look's confirm (`askQuestion()` in `pg_assistant_cards.js`), naming the number in the channel's words: "This changes 42 records at once. Go on?", or the delete and create variants (`confirm` on the card).
- Applied, the line reads "Being applied… 40 of 42 done". While the card stands on the screen of the one who applied it (`step` on the card), it asks `assistant_talk_decide` with decision `step` (the Workspace's `ws_ai_bulk_step`) for the next slice and is drawn anew. The screens' tick and the Workspace job (`ws_bulk_continue()`) finish what a closed screen left.
- Done, the quiet line is the channel's result sentence ("30 changed · 8 left as they were · 2 could not be changed").

## What does an MCP call's card show?
- "@server · Tool call: the tool", its arguments as rows, "This cannot be undone." in its first sentence, the warning ("This runs create_issue on @linear with your own account."), the quiet line "Runs with your own account on @linear.", then Apply and Dismiss. Apply asks once more with the warning (`assistant-card-asks-once-more.md`).
- With no account connected: the sentence "Connect your own account to @linear to run it: the call runs with it." (`blocked`) and no Apply. The channel's "Connect my account" button is not on the talk's card.

## Tests?
- `tests/assistant_panel_cards_test.php` (`test_assistant_cards_bulk_change_card`, `test_assistant_cards_mcp_call_card`).
