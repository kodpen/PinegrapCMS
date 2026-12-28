---
name: assistant-refused-field-leaves
description: propose_change: a refused field leaves the kept proposal, a cancelled booking with notify is refused at once, no card is told of while a change waits for a field
---

## Why was a cancellation asked for left without a card?
- Symptom (#22281, PR #22282): asked to cancel a booking, Pinegrap AI also gave `notify`. The change was kept as half a move that waits for `staff_id` or `start_at`, the answer's check dropped it, and proposing it again without `notify` still held it: 3 of 7 tries lost the card.
- Now `notify` beside a cancellation is refused in the same call, by name: the customer is always told of a cancellation. `ws_booking_move_fields_refusal()`; the rule for pairs is in workspace-change-moves.md.

## When does a refused field leave what is kept?
- `$state['fields_refused'][<change key>]` is set when a call on a kept change that did not stand is refused, and when an answer is sent back because kept changes were left out (`ws_ai_finish_answer()`, keys from `ws_ai_new_settle()`). It goes once the change stands.
- The next call on that record that leaves the field out takes it out of the change: `ws_ai_fields_let_go()` tries each kept field alone, then several, and drops only what makes the whole pass `ws_changes_input()`. Every other kept field stays. The answer names what left and why (`ws_ai_fields_let_go_told()`).
- This call's own fields are never dropped: they are refused with their reason. It holds for every kind.

## What if the proposal kept before was good?
- It stays as it was: the call that does not fit it is refused and the answer says "stands as it was, without this call".

## What is said while no card stands?
- "Not proposed yet: no card stands for it." (a field is waited for) or "Kept, not proposed yet" (a new record lacks fields); no `card` and no `words` are given then.
- An answer that counts a proposal where none stands: the server's line replaces words of up to 240 characters and opens longer ones (`ws_ai_new_none_first()`).
- A new record's single value that does not fit is refused at once, not kept in it.

## When is a value held against its field, and in which shape?
- At once for a new record and for a call with several fields, in the shape the kind keeps (`ws_ai_field_kept()`, `ai_change_fields.php`), through the converters `ws_changes_input()` uses: a task's label, column and department by name, its estimate as "1.5 h", a table row's cells, an own status, a short link's address, an amount in another currency. Held raw, each was refused as "not of the right kind" (issue 23034, #23038).
- A name that is not there is refused with the names there are; a person who may not make the change gets none of them, the check of the whole refuses. With no channel or table known yet, that check answers too. What is proposed stays as sent.
- A new converter in `ws_changes_input()` needs its line there. Not one that leaves out what it cannot read: an own plan's `steps` are held raw, or a step sent as a text would go unsaid.
- MCP, the Site API and an agent's job call `ws_changes_input()` alone, with no early check.

## Why does a search for the kind label name a task's labels?
- That kind is an order's shipping label. `search_records` of it adds `task_labels`, the request's channel's own and the team's (`ws_ai_task_labels_beside()`), or "which labels are here" is answered with none.

Tests: `tests/workspace_ai_proposed_names_test.php`, `tests/workspace_ai_change_fields_test.php`, `tests/workspace_change_moves_test.php`, `tests/workspace_ai_new_records_test.php`. Not tried with a real provider.

Related: workspace-change-moves.md, assistant-change-fields-one-call.md, assistant-booking-move.md, assistant-answer-counts.md
