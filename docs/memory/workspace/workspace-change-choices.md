---
name: workspace-change-choices
description: What a person sets as they apply a change card: a switch, a tick a step needs, an address typed in; how a kind declares one, which roads can never set it
---

## What is a choice of a change card?
- Something the person who presses Apply sets beside the button, and that is no part of the proposal (#21401). Three forms: `switch` starts off and the change runs without it; `tick` has to be set or the change does not run; `text` is an e-mail box that has to be filled in.
- A `text` choice is sent as `<key>=<address>` (encoded in the panel talk's `apply:`). What was typed goes to the writer alone and is kept nowhere; who may not press reads a sentence without it. The first is a quote's e-mail (`assistant-chain-quote-moves.md`).
- The first is the switch of `workspace-change-event-reserved.md`. The first tick is `late` of a return opened after its time (`assistant-chain-return-open-label.md`).

## How does a kind declare one?
- `choices` in its entry of the kinds (`changes.php`): key, form, label, actions, and the functions that say whether it shows, start it before the write and word what came of it. The header of `includes/workspace/change_choices.php` lists them.
- The card draws it with the server's own HTML (`ws_change_choices_html()`); a new kind needs no script.

## Who can set one?
- Only the press of a person on that card: `ws_change_apply()` takes it as an argument of its own, from the actions `ws_ai_change_apply`, `ws_ai_chain_step` (a step of a chain) and the panel talk's `apply:<key>`. A key the card did not show is dropped.
- No assistant, tier, leave, job, flow, application or "Approve all" sets one: a switch is off there, and a change with a tick or a box is refused with "This is applied only by a person who ticks …". A field of the proposal by that name is refused as unknown.
- "Approve all" and "Apply all" say so in their question while a switch is on, or a person would delete an event believing people are told.
- In a flow's box with several deciders the card says the sentence and offers no switch, since the last approval writes for all. So a change with a tick cannot be applied from such a box: settle that before a kind with a tick is sent there. A chain in such a box is the exception: the person who asked alone decides it and sets its ticks (`assistant-chain-apply.md`).

## Does a choice that is set stay when the card is drawn again?
- Yes, until the page is left (#21930). Before, the server's HTML came back with the switch off: a new question, an answer rated or the other card set aside undid it without a word, and Apply told nobody.
- `keepChoices()` in `pg_assistant_cards.js` (`window.pgAssistantCards.choices`) remembers it by the change's id and the choice's key, and sets it again on every card of that change: the Assistant's talk, a channel or a task, a job's card and its Compare drawer. Whoever puts `choices_html` into a page calls it on the holder.
- A tick a step needs comes back only beside the same sentence: a tick given to other words is asked again.

## Where is what was chosen kept?
- In the change's `snapshot`, key `choices`: whether it was set, and counts. No column. The decision and the applied card read the sentence from it.
- Undo and the "changed since" check read the change's `fields` alone, so a choice is never put back or compared as a value of the record.

Tests: `tests/workspace_change_choices_test.php` runs every road with both forms; `tests/workspace_change_choices_kept_test.php` draws a card again.

Related: docs/memory/workspace/workspace-change-event-reserved.md, docs/memory/workflow/decisions-made-product-301.md
