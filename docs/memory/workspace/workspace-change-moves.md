---
name: workspace-change-moves
description: Change card fields with no stored value (a note's group, a workbook's cells, a checklist tick): which stand alone, pairs Pinegrap AI names one by one, a late approval
---

## What is a move?
- A field of `ws_change_types()` whose column is `''`: the record holds nothing beside it. `ws_change_moves()` (`includes/workspace/change_moves.php`) lists those that change the record on their own; any other field without a column is a remark (a cancellation's reason, a file's version).
- An update of remarks alone is refused, "Nothing in it differs from what the record holds now." (`ws_change_does_something()`). Before PR #17566 every move was a remark: a note kept in a group, a group's position, a message's file edited, a flow run and a checklist item ticked alone could never be proposed (#17542, #17558).
- A new kind with such a field lists it there, or the field needs a column that reads empty (`product_attribute`).

## How does Pinegrap AI give two fields that go together?
- In one call, in `fields` (`assistant-change-fields-one-call.md`). A call may still give one of them alone: `ws_change_waits_for()` says what an update still needs (`share_channel_id` with `can_edit`; `version` with `cells`, `paragraphs` or `content`); `ws_ai_propose_change()` then keeps the first field, as it keeps an unfinished new record, and answers "Still missing for this change". The whole change is checked again when the answer is stored.
- A new pair goes into `ws_change_waits_for()`, or its first field is refused alone by the kind's check.
- Beside a field that rules the second out (`notify` with `status`, `opt_in` with `remove`, `replace` with `copy`) the first waits for nothing and is refused at once: the `$instead` table of the same function. A new pair is looked at for this too.

## When is a tick or a column out of date?
- `item_checked` and `item_cleared` (lists of numbers) keep each item's words in `from`, and the whole list in `from_items` where another item reads the same, `column` the task's status in `from_status` (`ws_change_item_kept()`); `ws_change_apply_record_check()` compares both (`ws_change_item_moved()`). Before, an item added at the top made a late approval tick another item, and a task completed meanwhile was opened again (#17559): the first column of every status is stored as 0.
- The card, the decision, the API and the Compare drawer show the item's words, not its number (`ws_change_item_show()`); the drawer does not let them be typed again. A proposal kept before this has no words: it shows the number and is not compared.

- `task_repeat`, `task_handover` and `task_restore` keep the whole state they were proposed against in `from_state` (`ws_ai_tk_state()`, `assistant-task-rest-writes.md`); `board_column` and `board_field` their name and the ones beside them (`ws_ai_bk_state()`, `assistant-board-writes.md`).
- A return's refund keeps the order's refunded amount in `from_refunded`; its writer compares it, not `ws_change_item_moved()` (`assistant-return-refund-moved.md`).

## Where is it tested?
- `tests/workspace_change_moves_test.php`; the kinds' checks at proposal time in `tests/workspace_change_kind_checks_test.php`.

Related: workspace-record-changes.md, workspace-change-names.md, workspace-task-parts-assistants.md, workspace-file-ai-writes.md, assistant-note-writes.md
