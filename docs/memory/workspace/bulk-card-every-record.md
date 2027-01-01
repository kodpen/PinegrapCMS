---
name: bulk-card-every-record
description: "Compare" on a bulk change's card: every record with its old and new value, loaded part by part, the rows that write over a filled field told apart and counted on the card
---

## What does a person read before Apply on a change of many records?
- Every record it reaches, in a channel and in the assistant's panel alike (#24279): "Compare" stands on every such card and opens "All rows", 50 records a part, no value shortened. The next part comes as the end of the list is reached, or with "Show more". Before, a channel drew five and the panel at most fifty.
- Architect (2027-01-01): Compare always comes and opens every record whole; those that write over a filled field are told apart and counted in the card's line ("27 records, 2 of them write over a filled field"); Apply is not blocked.

## Where is the code?
- `includes/workspace/bulk_compare.php`, loaded by who calls it. The action is the single card's, `ws_change_compare`: `ws_change_compare()` asks the place, the answer and the card first, then `ws_bulk_compare()`. The first answer brings the `keys` of all records; each later part is asked for by its `keys`, so a record changed meanwhile pushes no other out of the list. `read` says how many are done: a part ends early at 400 KB or 2 seconds.
- The window is `records()` in `assets/js/pg_assistant_cards.js`, for both screens.

## Where do the old values come from?
- While the card waits: from the record, as Apply will find it. A record changed since a value was proposed for it says that it is left as it is; so does one that already holds the value.
- Once decided the record holds the new value. The first 50 (`WS_BULK_ROWS`) keep their sides in the proposal's `snapshot`; every other says "What it holds now", its Before "Not kept". Never call a live value "Before" there.
- Kinds whose card holds every row (tasks, plan items, orders, reminders, pictures, new records, e-mail conversations) tell both sides from what is stored, at any time.

## What counts as writing over?
- `ws_bulk_over()`: the field holds something and gets another value, an empty one too. The same value again does not. A yes or no and a choice never count (they always hold one), nor does an amount or a number of 0. Changes by percent count: every priced record is written over.
- Counted over all records at the proposal (`over` in the rule; of cards with every row, flags on the rows), and those stand first on the card and in the window. Where all are, the line says it and no row is marked. Deletions and new records say nothing.
- `workspace.changes.propose` answers it as `writes_over` in the card's `many`; so is the assistant told.

## Who sees which records?
- Whoever the card is open to (`ws_change_sees_many()`). Tasks, plan items: the rows the reader could read alone; e-mail: those of channels they read; the count is of those rows too. A record the person who asked may not change is a row with its kind alone: its name is not read.

## What does it cost?
- Sandbox, 500 products (confirmed 1, 2027-01-01): one part 65–90 ms and 563 queries (11 a product, `ws_change_record()`), 10 KB; 50 descriptions of 1,700 characters replaced whole 1.2 s. The card 1.7 KB, without the 4.9 KB of rows it carried.

## What was left?
- "See the difference" of a flow's job (`assist_bulk.php`) still lists the 50 kept rows.

Related: docs/memory/ui/assistant-panel-cards-rows.md, docs/memory/workspace/assistant-card-difference.md, docs/memory/workspace/assistant-bulk-work.md
