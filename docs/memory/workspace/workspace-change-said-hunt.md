---
name: workspace-change-said-hunt
description: Bug hunt of what an applied change says beside itself, and to whom (#23956, 2026-12-31): what was fixed, what was tried and read clean, what was left
module: assistant_panel
---

## What was fixed? (#23956)
- An erasure read the row numbers of a card of payment reminders as account ids: the person's name stayed, and a card of others could be emptied (`core/erasure-workspace-copies.md`).
- What a written row of a card of many orders made is read by the right of what it names (`workspace-change-said-by-right.md`).
- Leaves given on one card of plan items said nothing of the bookings they fall on; a leave on a card of its own did.
- Who approved a bulk change of a job for another person read "The change was applied." while it was still being written, and where every record was refused.
- After Undo on the Assistant's card a screen reader was not given what undoing it said.
- A long address in a sentence ran out of the channel's card at 390 px; the job's row, the Assistant's card and the dialog wrap it.

## What was tried and is right? (sandbox, five readers with different rights, confirmed 1, 2026-12-31)
- The channel's card, applied and undone, a bulk change with some records failed, and a job's rows: administrator, manager, a user with orders alone, one with nothing, the person the job runs for. 1,440 and 390 px, light and dark, Turkish and German sentences.
- A list of 40 cards: about 4 queries a card, and up to 4 more a card for a reader whose right is asked per record; 40 cards with two sentences each took 7 to 30 ms.

## What was read and is right?
- Two approvers at one moment: one takes the change (`status = 'applying'`), the other's press is refused or counted. A change undone is never applied again: it is proposed anew, on a row of its own.
- A bulk change of an earlier version kept bare words, which its card passes over: its decision holds them.
- Copies: a forwarded or quoted message, a discussion's copy, search and the channel's export hold a message's text, where no sentence stands. Guests are given no change cards.
- A right taken away: the next drawing of the card asks it anew. The person the change was written for goes on reading what it said, as decided.
- What the assistant is told of a written row leaves its words out (`ws_bulk_work_told_groups()`).

## What was left?
- A chain's card loses what its steps said when the page is loaded again: #23959.
- A bulk change keeps ten sentences; more are not counted anywhere.
- A sentence is kept in the language of who applied the change and read in it by everybody.
- `GET /workspace/changes` gives no sentences: only the answer of a press does.

Related: docs/memory/workspace/workspace-change-said-by-right.md, docs/memory/workspace/workspace-change-applied-said.md, docs/memory/workspace/bulk-cards-unread-hunt.md
