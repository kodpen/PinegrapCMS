---
name: assistant-answer-counts
description: Pinegrap AI's answer held against the proposals that are kept (AA1): which new record a call goes on, one card for a repeated one, what is left out, told once, the server's line under it
---

## Which new record does a propose_change call go on?
- `ws_ai_new_pick()`: the name in `new` decides. With none: the only new record of the kind, or the last one when it alone lacks the field; a record's own name (its title) given anew begins another one; when two could be meant the call is refused with their names, never guessed. The tool answers the name ("new:2").
- `action` delete with a name takes the record out of the answer; update with a name sets a field of it.
- A flow's job keeps one new record (`task:create:new`); the asker's own status and quiet hours are one each.

## When are two records one card?
- `ws_ai_new_once()`, when the answer is written: all fields equal, or the same task from both `propose_task` and `propose_change` (same title, same people), is one, and what named the second names the first. Two equal ones the person asked for: `again` true. The same work for another person is not equal. A bulk change whose every row stands on a card of its own is left out; equal cards of two answers: `assistant-one-job-one-card.md`.
- The nudge "call propose_task" is not given when a new task is proposed already: it made the pair.

## How are the words checked?
- `answer` says in `proposals` how many proposals its words name. `ws_ai_new_settle()` checks every proposal on its own: one that cannot be kept is left out and never takes the others with it. When something is left out, more is said than kept, or all was refused, the model is told once (`cards_nudged`) and answers again.
- What still differs the server writes under the words (`ws_ai_new_line()`): "Not proposed: …" with the reason, "No proposal stands under this answer.", and with no other reason "Not everything this answer names stands under it.". A chain another one took the place of is named by its record (assistant-chain-second-record.md). No line counts the cards: the person sees them.
- Counts only, never words: an answer comes in any language. `ws_ai_asks_for_task()` reads words and stays a nudge; `ws_ai_claims_done()` reads what was asked too (assistant-done-claim.md).
- The last turn and an answer closed for the allowance go the same way (`ws_ai_new_agreed()`), a long answer is cut before the line. Words that count a proposal where none stands give way to the line, or follow it when long (assistant-refused-field-leaves.md).
- A proposal refused or cut off (arguments that are no JSON) holds back an answer of the same turn (`ws_ai_holds_answer()`).
- Claude's answer route refuses the whole answer with 422 naming changes[i] instead, so nothing is stored that differs.

## And the eleventh change?
- Refused to the model; under the answer: "An answer takes at most 10 changes, so the rest is not proposed yet…", and in a talk "Go on" stands there. Ten changes and ten tasks, as before.

Related: assistant-new-records.md, assistant-job-goes-on.md, pinegrap-ai-parity-writes.md
