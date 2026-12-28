---
name: assistant-card-asks-once-more
description: When Apply on an assistant's card asks once more (channel, Assistant column, a job's work card, one row applied alone), where the question is said, what asks nothing (#22323, #22759)
module: assistant_panel
---

## When does Apply on an assistant's card ask once more?
- When the card carries a warning, mild or not, in a channel, in the Assistant column and on the work card of an assistant's job (its Approve and the one of "See the difference") alike: the question is the card's own sentence. Dismiss, or no answer, writes nothing.
- A bulk change asks with the number of records it reaches, never with a warning beside it (`assistant-panel-cards-bulk-mcp.md`).
- "Apply … alone" on a row of a card for many asks with that row's own sentence (`asks`); a row without one, and the X that takes a row out, ask nothing.
- A card with no warning is applied at the first press. "Cannot be undone" (`lasting`) alone does not ask: a new kind that cannot be taken back says so in its `warning`.
- What was chosen on the card is said after the sentence (an e-mail address, a ticked box), as the channel says it.
- In the column the warning stands under the button's word as the dialog's title, with the soft danger button and the focus on Cancel; a bulk change's short question stays the title.

## Where is it made?
- One place says the question: `ws_change_press_asks()` (`change_card_warning.php`); a row's own comes from `ws_bulk_work_rows_for()`. A new door reads one of the two.
- Assistant column: `confirm` and a row's `asks` of `ws_talk_change_card()`, asked by `askQuestion()` in `pg_assistant_cards.js`; "Allow for good" asks it too. The canvas and the phone draw this same card; the dashboard has no door of its own.
- Work card and its drawer: `data-asks` on the button (`ws_change_asks_attribute()`), asked by `asksFirst()` in `workspace_assist.js`.
- Channel: `applying` in `workspace.js`, from `change.warning`.

## Which symptom did it fix?
- The closing of a calendar day took the dates off and wrote to everybody who reserved at one press in the Assistant column, where the channel asked first (#22323).
- One press on a row's tick in the column issued that order's invoice (#22759); Approve on the work card deleted a product or changed many records at one press, and its row did not say the warning.

Tests: `tests/assistant_panel_cards_test.php`, `tests/assistant_card_press_test.php`, `tests/workspace_flow_assist_card_test.php`.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/workspace/assistant-card-way-back.md, docs/memory/commerce/calendar-close-day-proposed.md
