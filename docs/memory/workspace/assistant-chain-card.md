---
name: assistant-chain-card
description: The data of a chain's card (ws_change_chain_card): head, steps, marks, choices, money, which presses it takes; what stands in place of its steps in a list of changes, and the result line
---

## What gives the whole data of a chain's card?
- `ws_change_chain_card($viewer, $chain_id)` in `includes/workspace/change_chain_card.php` (#21577); null for a reader who may not see the channel or the task. `ws_ai_chain_step` answers with it as `data.chain` on success and as `chain` beside an error.
- Top: `id`, `state` (waiting, running, stopped, done), `total`, `applied`, `next` (position, 0 when done), `asker`, `proposer`, `decision_id`, `decided`.
- `head`: `html`, `text`, `meta` of the record it is about.
- `can_apply`, `can_try`, `can_leave`: the presses this reader may make now; all false for anyone but the person who asked.

## What does a step carry?
- `position`, `change_id`, `type`, `type_label`, `action`, `action_label`, `record_html`, `record_label`, `fields` (label, from, to, html), `reason`, `warning`, `error`, `made_html`, `chosen`, `can_undo`, `found` (what the look after applying found: `assistant-looks-after-apply.md`; money a cancelled order still owes: `change-order-cancel-money.md`; or null).
- `beside`: what applying the step said, after its Undo what undoing it did (text, label, url), each reader by their own right (`workspace-change-said-by-right.md`). Drawn under the step, also after the page is loaded again; the card's own warnings leave out what a step says (#23959).
- `file` (url, word, note): the document the step made, or null; `files` of the card: the tick that puts them in the channel: `assistant-chain-pdfs.md`.
- `state`: waiting, running, done, failed, left, undone. `already`: the record was there before the step ran.
- `marks` (key, text): "Cannot be undone", "E-mails the customer" (also a form step that completes a submission whose form writes to its visitor), "Calls the carrier", "Sent to the provider". `after`, `after_text`: the steps it waits for.
- `choices` (key, form, label, off, on): what the person sets at the press, with its count of people; on a waiting, failed or stale step. `money` of the card: position, amount, where, `with` and `instead`, of a step that gives money back (`assistant-chain-money-ahead.md`). Both only for the person who asked.
- `hidden`: a reader without the kind's right gets the kind's word as its `title`, with no value, record, choice or money, and of the marks only "Cannot be undone".

## What does a list of changes show in its place?
- One card: `ws_change_chain_cards()` for a talk, the panel's column and the Studio, `chain.card` on the first entry for a channel and a task (`ws_changes_map_chains()`), both in `change_chain_cards.php` (#21856). Its id is `chain:<id>`, so nothing that decides single changes takes it. How it is drawn: `ui/assistant-chain-card-drawn.md`.
- The API still answers a change a step, from `ws_changes_map()` alone.

## What is the result line?
- One locked decision under the answer once the chain is done, or its rest left: a numbered line a step, with the record's tag, and "not applied" with the reason where every reader may know it. A step undone before the chain ended reads "undone" and is not in the count (#22652). A return's move is named ("Return approved"), its values are not. The person who asked is told once, at the end.

Related: docs/memory/workspace/assistant-chain-apply.md, docs/memory/workspace/workspace-record-changes.md
