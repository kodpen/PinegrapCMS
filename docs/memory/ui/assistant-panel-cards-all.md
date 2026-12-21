---
name: assistant-panel-cards-all
description: Under an answer in the Assistant, "Apply all (9)" and "Dismiss all" decide its waiting cards in one request; the line a card decision writes is not drawn in the talk
module: assistant_panel
---

## When is the row drawn?
- Owner (2026-12-16): the proposals of one answer are also decided together; ten pages proposed on ten cards were ten clicks (#15755).
- Under the last card of an answer while two or more of its cards wait with a button: `ws_talk_bulk()` (`includes/workspace/assistant_talk_cards.php`, pure) gives the line's `bulk` (`apply`, `dismiss` counts) or null.
- A card decided, one that says "Decide it in the Workspace.", a design proposal's card (string id, `pg_design_ai_talk_card_id()`) or a site settings card (`alone`, applied by itself, `plans/assistant-reach-settings.md`) is not counted and not decided by the row: each is decided on its own card. `ws_talk_bulk_takes()` is the one test both the count and `ws_talk_decide_all()` use, so the figure is what is applied. A design proposal's decision answers no `bulk`, so the row stays as it was.
- "Apply all (9)" (fill, left; the figure counts the cards Apply may apply, so a card the person may not change is not in it) and "Dismiss all" (ghost, right). Drawn by `cardList()` in `assets/js/pg_assistant_cards.js`, wherever `pgAssistantCards.under()` draws.
- A single card's Apply, Dismiss or Undo answers `bulk` too, so the row leaves once fewer than two wait. There is no "Undo all".

## What does a press do?
- "Apply all" asks first in the look's confirm (`pgConfirm`, "Apply 9 changes?"); "Dismiss all" does not ask.
- One request: `api.php assistant_talk_decide` with `message_id`, `all: 1`, `decision` apply or dismiss, to `ws_talk_decide_all()`. It refuses an answer that is not a line of the person's own talk, then sends each waiting card through the Workspace's own `ws_ai_change_apply` / `ws_ai_change_dismiss` via `ws_handle_action()`, with the person's rights. No second road writes a change; no new action, table or column.
- The answer's cards come back whole: its changes and, for a page's request, its design proposals' cards (`ws_talk_answer_design_cards()`). Before, "Apply all" dropped the design cards from the answer until the talk was opened again.
- A change that fails does not stop the rest. The answer is the cards as they stand after (one still waiting carries `trouble`, its failure's sentence, shown on the card), the row, and one sentence from `ws_talk_bulk_sentence()`, counted from the cards after the press (`assistant-panel-cards-all-count.md`).
- A card the leave left to the person keeps "This cannot be undone, so it is asked." while it waits after any decision: `ws_talk_answer_cards()` and `ws_talk_extras()` set `asks` through `ws_talk_cards_asks()`; a decided card loses it (#16853).
- While it runs every button under the answer is off.
- A change the record moved under (status `stale`) now has its card line too: "The record changed after the proposal, so it was not applied.", with the failure's triangle (`is-trouble`, the sentence wraps beside it). Before, such a card showed neither a line nor buttons.

## Why is a decision's line not in the talk?
- Owner (2026-12-16): ten applied cards came up as ten of the person's own bubbles when the next line was sent. Each applied change writes a `decision` message under the answer (`parent_id`) in the decider's name.
- `ws_talk_line_left_out()` drops a `decision` line with a parent from `ws_talk_view_lines()`: the card's own line says it. The message stays in the conversation, so what the assistant is told and what a channel shows do not change.
- `ws_talk_last_line()` (the dashboard card) reads a page of `WS_TALK_LINES` rows, so a run of decisions does not leave it empty.

## Tests?
- `tests/assistant_panel_cards_test.php` (`test_assistant_cards_bulk_row`, `_decided_together`, `_decision_line_left_out`); `tests/workspace_assistant_talk_cards_asks_test.php` (the leave line).

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/ui/assistant-panel-cards-all-count.md
