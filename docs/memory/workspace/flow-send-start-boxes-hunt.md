---
name: flow-send-start-boxes-hunt
description: Bug hunt of the boxes a flow starts and reaches people with (2026-12-22): start keys, mention, join, sending hours, no-order start; what was fixed, what read clean, what was left
---

## What was fixed?
- One start, two runs: a request that died after its flow started left the start to be carried out again by a new anchor run, whose number was the key, so a second run sent everything twice. `ws_flow_anchor_start_key()`: `event:<number>-<second queued>` (the payload's `_event`, given by `ws_events_start()`, never kept in the run), `at:<anchor>:<time due>`, else `sched:<anchor run>` (a join, by hand, a chain).
- A customer who stopped ordering was started again after their contact was merged: the key names the contact, and a merge gives the order to the one that stays. The scan now looks for the last order in the keys (`ws_flow_no_order_started_where()`).
- A mention was looked for in the plain text, where a tagged department, person or application reads `@name` and code loses its signs: tagging the department Stok, or writing the mention in a code span, started the flow Stok. Now `ws_flow_mention_words()`.
- A join box on a private channel went on starting its flow, newcomer's name and all, after the flow's owner had left the channel. `ws_flow_anchor_start()` asks the channel again (`ws_flow_join_refusal()`), as it does for a row and a mention box.
- An event's payload over 8 KB (a table row with a long text, a long guest message) was dropped whole, so the run knew no record and every `{{trigger.*}}` was empty. It is kept whole; the queue's TEXT column bounds it.
- A box waiting for its sending hours kept "sends at Tomorrow 09:00", read as another day after midnight, on the run view and in webhooks. Now the date (`ws_flow_hours_moment()`).
- A box whose channel its drawer does not offer (left, archived, deleted) read as if none were chosen (join: "Any public channel"). It says the drawer's "A channel you do not read"; the "none" words are for `channel_id` 0 only (`channelMeta()`, `workspace_flow.js`).
- Tests: `tests/workspace_flow_send_start_hunt_test.php`.

## What read clean?
- Sending: the SMS box's number (local, +90, 00, a landline), consent asked at the run and again by the queue, one queue row per run, pass and box; the record's person of an order, form, booking, contact, received e-mail and reservation read with the owner's rights; opt-out, İYS and bounces; a Try and a trial queue nothing.
- Contact group: a group turned to rules, deleted or out of reach is refused at the run; a contact already there leaves `changed` 0 and announces nothing; no consent is written; the flow's own add does not start it again.
- Sending hours: the clock change (the hours are set on the day's own clock), no day chosen, an end before the start, a wait after another wait, tries given back. Hours over midnight are not offered.
- Mention: an edit, a forward, a discussion, a guest and an agent start nothing; a rename counts at once; two flows of one name in one channel start one of them.
- Time rules: monthly on the 31st, 29 February, a time missed while the runner stood still runs once.
- Webhooks: each move told after its own counted write; names, sentences and values only for a public channel.

## What was left?
- #17814 a contact merged while a run about it waits; #17815 "Tomorrow" kept by a table box that waits (`ws_step_row_wait()`; the Wait, retry and task boxes: `workspace-flows-wait-date.md`); #17816 a join's start repeated after a broken request; #17817 the e-mail box writes to a marketplace's buyer (a decision).
- A failed box names an empty table cell by its column to whoever reads the run, webhooks included, while a table box's sentence keeps its columns back; the naming is the owner's (`workflow/decisions-made-workspace-10.md`).
- An event kept before a flow is published but worked off after it starts that flow.
- No database run: the queue's repeat and the merge are read in the code and tested on the pure parts.

Related: docs/memory/workspace/workspace-flows-overview.md
