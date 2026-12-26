---
name: workspace-change-asker
description: What the person who asked for a change reads on its card once there is a record: its values, reason and refusal follow the record's right at each read, else kind and number; the exceptions
---

## What does the person who asked read?
- Architect (2026-12-26): they keep the line that a proposal was made and what became of it, by kind and number ("Page #4 was changed"). Its values, reason and refusal follow the record's right, asked at each read, by the rule of every other reader (`workspace-change-readers.md`).
- `ws_change_asker_reads()` (`change_names.php`, pure) says when having asked is enough; `ws_change_sees()`, `ws_ai_tk_sees()` and `ws_ai_bk_sees()` ask it.

## When is having asked enough?
- A record not made yet (`record_id` 0) and new records in bulk: there is none to ask. Once made, the record is asked.
- A kind that is closed (no right, no gate).
- No role is let through for having asked: a manager reads the records their role opens, and of one they lost (somebody's private note, a person's own plan, what stands in a private talk) kind and number, like anybody else (architect, 2026-12-26).

## And a change of many?
- `ws_change_sees_many()` asks every record it reaches, of who asked too. Bulk tasks and plan items: each row by `ws_change_sees()`, without the cut to the first five other readers get.

## A record that was deleted?
- It is gone, so a card that asks the record shows its kind and number alone, also after the own deletion of who asked. The card then says only "This deletes the record for good."; that what it held stays is said only where a right alone opens the kind (`ws_change_deleted_kept()`).

## Where else is a proposal told to who asked?
- In a talk with an assistant: the told block and `read_card` ask `ws_change_values_read()` with the asker's access now, and give the title and state alone where it says no.
- The API's answer is the card's (`hidden`, no fields, no reason).

## And a flow draft?
- The same rule by `ws_flow_draft_sees()` (`flow_draft.php`): the flow it was opened as, else the one it changes (`ws_flow_draft_about()`), asked with `ws_flow_for()`; a flow not made yet stays with who asked (`workspace-flow-draft-readers.md`).

## How is it tested?
- `tests/workspace_change_readers_test.php`, `tests/workspace_change_open_test.php` (who asked beside every other reader, kind by kind), `tests/workspace_request_steps_test.php` (a manager and a note taken back: card, API, `read_card`).

Related: workspace-change-readers.md, channel-readers-open-record.md, assistant-talk-cards-read.md
