---
name: assistant-talk-panel-cards
description: Plan assistant-talk, step AT6 in detail: the panel Assistant's work list, a proposal's card with Apply, Compare and Dismiss, link buttons under an answer, the assistant picker
priority: 6
---

## The work list and the card
- While a request runs, its steps are rows under the person's words (the request's `ai_steps`): a spinner on the running one, a check on a done one; they fold into "3 steps" when the answer comes.
- A change the answer proposes is a card (board C), from the answer's `ws_ai_changes` rows: a title with the record's icon ("New product: Ceramic mug"), at most 6 rows and "2 more", a foot with "Apply" filled, "Compare" quiet, "Dismiss" as a ghost at the right. The foot wraps in a narrow column.
- The buttons call the Workspace card's own deciding functions with the person as the decider; no second road writes a change. Decided: a quiet line "Applied · 15:24", with "Undo" where the change can be undone, or "Dismissed".
- "Compare" opens the change's before and after in a modal; a change with nothing before it (a new record) draws no Compare.

## Link buttons and the picker
- Under an answer, the records and screens it names become small quiet buttons ("Open visitors", "Home page"). The server builds them from the answer's references (`ws_refs_resolve()`) and the panel's own screen list; a model's own address is never made a button, and a record the person may not open gives none. They open in the same tab; the column stays open.
- The picker (board G): with two assistants the name in the writing box has a caret and opens a list upward: each one's picture, name and the time of its talk's last line, a check on the chosen. Choosing shows that talk and is kept with the open state. With one assistant there is no caret.

## What must not be skipped?
- Search first: the functions the Workspace's change card calls to apply, dismiss and undo a `ws_ai_changes` row; the panel calls those and nothing else.
- Keyboard: the picker is a `listbox`; a decided card's buttons leave the tab order.
- `tests/assistant_panel_cards_test.php`: the card's states; a decider who may not make the change refused; a link button refused for a record the viewer may not open; a model's own address never a button.
- `ui/assistant-panel-cards.md` is written.

## Screen check?
- Light and dark at 1440 and 390 px: the work list running and folded; the card waiting, applied (with Undo) and dismissed; Compare's modal; an answer with link buttons; the picker.
