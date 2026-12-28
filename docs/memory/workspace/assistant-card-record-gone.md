---
name: assistant-card-record-gone
description: The card of a proposed change whose record was deleted for good says "The record is gone." and offers Dismiss alone, in a talk, a channel, on a job's card, on a change to many and in a chain
module: assistant_panel
---

## What does a card show once its record was deleted for good?
- "The record is gone." and Dismiss, no Apply, `can_apply` false in the API too. Before, the card said "Deleted record" and still offered Apply, whose press was refused (issue #22713).
- `includes/workspace/change_gone.php`: `ws_change_gone_ids()` finds them with one LEFT JOIN a table, so a read that fails tells nothing gone; `ws_change_gone_told()` lays `record_gone` and `blocked` on the entries of `ws_changes_map()`, before the chain's steps are read. The deciders of a job (`ws_assist_decide_entries()`) keep it.
- Asked only for changes still waiting. The site's settings and the maintenance page are always there. A new record has none to be gone, but a new task may tag one that is: `assistant-card-tag-gone.md`.

## And a record in the Recycle Bin?
- It is still there, so its card keeps Apply: a product, a product group, a page or a file can be restored first and the change applied then. Pressed before that, Apply is refused with where the record is, and that press closes the proposal as failed (tried on a product, 2026-12-28).

## A change to many?
- Gone when it names its records (picked, a value each, pictures, tasks and the like) and none of them is left. With some left Apply stays, and the missing ones are left out as it runs. One that looks for its records at the press (all, a group, a search) is never gone.

## A chain?
- The step says it, its tick is off and cannot be set, and so are the steps that wait on it (`ws_change_gone_steps()`). Apply takes the others. With none left that can run, or once the chain stopped at that step, only Dismiss or "Leave the rest".

Tests: `tests/workspace_change_gone_test.php`, `tests/assistant_chain_card_test.php`.

Related: docs/memory/workspace/assistant-card-tag-gone.md, docs/memory/workspace/assistant-chain-card.md, docs/memory/workspace/assistant-card-way-back.md, docs/memory/workspace/workspace-record-changes.md
