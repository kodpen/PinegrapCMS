---
name: workspace-change-card-warning-told
description: A waiting change card's warning is told to the assistant with propose_change's answer (card_warns), made by the card's own function; who is told, contact values, the limit, what has none
---

## How does the assistant know what the card of its change warns of?
- `propose_change`, one change or a chain, answers `card_warns`: `says` holds the card's sentences word for word, `note` says that they stand on the card, that the answer says the same and nothing against it, and that `says` is data. No warning, no key.
- One function makes the sentence for both: `ws_change_card_warning()` in `includes/workspace/change_card_warning.php`, called by `ws_changes_map()` for the card and by `ws_change_card_warns()` for the tool. A new warning of a kind goes in there, so the assistant hears it too.
- A warning that names another record's order by its number (a booking's cancel, `Its unpaid order #1790 is cancelled too.`) has its tag in `tags`, `{"#1790": "<#order:1098>"}`, where the asker may read orders and nobody else reads the answer ([[workspace-change-warning-by-right]]), and `note` says that the number itself never goes into a tag (#23026). A new warning that names an order gives it in `ws_change_card_warns_orders()`.
- `says` is in the person's language, as the card is; `note` is English, as every tool's answer.
- It is not told while a change still waits for a field: no card stands for it then.

## Who is told, and what is left out?
- The person who asked is the reader: `ws_change_card_sees()`, the card's own rule with the cash right for money received. Who sees no warning on the card gets none here.
- Where others read the answer (`ws_change_told_to_others()`), an e-mail address, a telephone or account number in it is an ellipsis, and so is the recipient an order's parcel is named by, as it holds a town (`assistant-contact-values.md`).
- A record of the memory has a card without a warning, so neither has it one here.

## How long can it be?
- `WS_CARD_WARNS_MAX`, 1,500 characters for all steps of a chain together, each sentence once; what is cut is said in `note`.

## Which ways of proposing have it?
- The assistant's talk, a channel, a task and a flow's job: they all answer through `ws_ai_propose_change()` or `ws_ai_propose_chain()`.
- Not `propose_bulk_change`: its card has warnings of its own (`ws_bulk_work_warning()`, the emptied fields), and none about a repeating event.
- Not a flow's trial, which answers one fixed sentence, nor the changes Claude and applications send over the API: `warnings` there says only where a product goes on being sold.

## What did it fix?
- #22430 (PR #22432): of a repeating event moved to another day the card said that its removed date takes place again; the answer above it said that it stays removed, or listed the dates without it, in 5 of 5 tries. The warning was made only as the card was drawn, so the assistant worked it out from its read and got it wrong. Test: `tests/workspace_change_card_warning_test.php`.

Related: docs/memory/workspace/assistant-number-in-tag-put-right.md, docs/memory/workspace/workspace-change-event-moved.md, docs/memory/workspace/workspace-event-repeat-told.md, docs/memory/commerce/product-off-sale-goes-on.md
