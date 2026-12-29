---
name: assistant-bulk-cards-hunt
description: Bug hunt of one assistant card that changes many records (orders, reminders, tasks, plan items, records by filter): what was read, what was fixed, what is left
---

## What did the hunt of the cards of many records read?
- The one engine that works the rows (`includes/workspace/bulk.php`, `bulk_work.php`), the kinds on it (`bulk_orders.php`, `bulk_reminders.php`), a flow's assistant (`assist_bulk.php`) and the rows' buttons in the panel's column and the Workspace: proposal, "Apply", "Apply … alone", a run cut off, "Undo". Read in code; the fixes ran in tests over rows in memory.

## What was fixed? (PR #22610)
- One tracking number given for an order with several addresses made a shipped row for each address, and each customer mail told the same number. Now the row is refused and asks for `address_id`.
- An orders card with one waiting row was applied with no question, though no step has an Undo.
- A bulk change that matched over 1000 records only at "Apply" wrote the first 1000 and said nothing of the rest; a delete took records that came to match after the card said its count.
- A `filter` by department looked through the first tasks of all departments only: "No record matches" on a site with many open tasks.
- An Undo of many tasks cut off in the middle left the card "undone", the rest never to be put back, and no row said so.

## What was read and is right?
- Two presses of one card, two Undos, two workers: one wins (`ws_change_apply()`, `ws_agent_change_undo()`, `ws_bulk_step()`'s lock).
- A row changed, deleted or no longer allowed since: left out or failed, row by row. A paid account gets no reminder.
- A made task taken back goes to the Recycle Bin, unless somebody else worked on it since (#23520); a plan item is compared field by field first.
- A record written as the request dies may be made and not counted: decided (`workspace-bulk-create.md`).

## What is left, and small?
- The refusal of a task filter over 200 says how many were counted before the search stopped, not how many match.
- When the account that pressed "Apply" is deleted while its run goes on, the card ends "Invalid request." and does not say what was written.
- A task row the request died in stays "Not known": neither settled nor undone. In an Undo such a row is told as changed since, though it went back.
- The orders card's heading counts the rows left out after a card was closed.

Related: docs/memory/workspace/assistant-bulk-work.md, docs/memory/workspace/assistant-chain-many-orders.md, docs/memory/workspace/workspace-bulk-update-rules.md
