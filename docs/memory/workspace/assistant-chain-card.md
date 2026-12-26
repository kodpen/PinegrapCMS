---
name: assistant-chain-card
description: The data of a chain's card (ws_change_chain_card): head, steps, marks, choices, money, which presses it takes; how a step is drawn on the older cards, and the result line
---

## What gives the whole data of a chain's card?
- `ws_change_chain_card($viewer, $chain_id)` in `includes/workspace/change_chain_card.php` (#21577); null for a reader who may not see the channel or the task. `ws_ai_chain_step` answers with it as `data.chain` on success and as `chain` beside an error.
- Top: `id`, `state` (waiting, running, stopped, done), `total`, `applied`, `next` (position, 0 when done), `asker`, `proposer`, `decision_id`, `decided`.
- `head`: `html`, `text`, `meta` of the record it is about.
- `can_apply`, `can_try`, `can_leave`: the presses this reader may make now; all false for anyone but the person who asked.

## What does a step carry?
- `position`, `change_id`, `type`, `type_label`, `action`, `action_label`, `record_html`, `record_label`, `fields` (label, from, to, html), `reason`, `warning`, `error`, `made_html`, `chosen`, `can_undo`, `found` (what the look after applying found, or null: `assistant-looks-after-apply.md`).
- `state`: waiting, running, done, failed, left, undone. `already`: the record was there before the step ran.
- `marks` (key, text): "Cannot be undone", "E-mails the customer" (also a form step that completes a submission whose form writes to its visitor), "Calls the carrier", "Sent to the provider". `after`, `after_text`: the steps it waits for.
- `choices` (key, form, label, off, on): what the person sets at the press, with its count of people. `money` of the card: position, amount and where, of a step that gives money back. Both only for the person who asked.
- `hidden`: a reader without the kind's right gets the kind's word, with no value, record, choice or money.

## What do the older cards show?
- Each step as an ordinary change card with no button and "Step 1 of 3. The steps are applied together, in order, by …" (`ws_change_chain_entries()`), in a channel, a talk, a job's card and the API. No screen has a button that applies a chain yet.

## What is the result line?
- One locked decision under the answer once the chain is done, or its rest left: a numbered line a step, with the record's tag, and "not applied" with the reason where every reader may know it. A return's move is named ("Return approved"), its values are not. The person who asked is told once, at the end.

Related: docs/memory/workspace/assistant-chain-apply.md, docs/memory/workspace/workspace-record-changes.md
