---
name: assistant-card-asks-once-more
description: When Apply on an assistant's card asks once more, in a channel and in the Assistant column alike: the card's own warning, the choices set on it, what asks nothing (#22323)
module: assistant_panel
---

## When does Apply on an assistant's card ask once more?
- When the card carries a warning, mild or not, in a channel and in the Assistant column alike: the question is the card's own sentence. Dismiss, or no answer, writes nothing.
- A bulk change asks with the number of records it reaches, never with a warning beside it (`assistant-panel-cards-bulk-mcp.md`).
- A card with no warning is applied at the first press. "Cannot be undone" (`lasting`) alone does not ask: a new kind that cannot be taken back says so in its `warning`.
- What was chosen on the card is said after the sentence (an e-mail address, a ticked box), as the channel says it.
- In the column the warning stands under the button's word as the dialog's title, with the soft danger button and the focus on Cancel; a bulk change's short question stays the title.

## Where is it made?
- Assistant column: `confirm` of `ws_talk_change_card()`, asked by `askQuestion()` in `pg_assistant_cards.js`; "Allow for good" asks it too.
- Channel: `applying` in `workspace.js`, from `change.warning`.

## Which symptom did it fix?
- The closing of a calendar day took the dates off and wrote to everybody who reserved at one press in the Assistant column, where the channel asked first (#22323).

Tests: `tests/assistant_panel_cards_test.php`, `tests/assistant_card_press_test.php`.

Related: docs/memory/ui/assistant-panel-cards.md, docs/memory/workspace/assistant-card-way-back.md, docs/memory/commerce/calendar-close-day-proposed.md
