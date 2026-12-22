---
name: task-files-approval-hunt
description: Bug hunt of a task's files, cover picture and Customer approval form (2026-12-22, #17579): the eight faults fixed, the approval form's draft, what read clean, what was left
---

## What did it fix?
- Files (`workspace-task-files-adding.md`): a stale description saved after an upload; a file left untagged when another task was opened; a tag cut off a full description; a file that could not be taken off.
- Cover: a choice did the opposite when somebody had changed the cover since the box or menu was drawn (`workspace-task-files-cover.md`).
- Customer approval: the three below.

## Where do the approval form's words stay?
- `drafts` in `workspace_task_approval.js`, by task, until sent or cancelled: every save, "Send the link again" and a second opening draw the part again and emptied the form before. An answer that comes after a redraw is drawn on the part shown then (`current()`); the focus goes to "Ask the customer to approve".

## Which deadline does the form take?
- 18:00 of the day chosen. From 17:58 the calendar starts at tomorrow (`firstDay()`); before, today was offered and refused.

## What when the e-mail cannot be sent?
- `ws_approval_create()` answers `unsent`, the names no link went to; the task page warns instead of "The approval request was sent.". "Send the link again" that fails is an error. Happens on a site with no running scheduled job, where the mail is sent at once.

## What read clean?
- `ws_task_cover_choice()`, the rights of a cover and a file, the clip's count against "Files", the cover box and its Esc and focus, one refused file of a drop, the request about a task finished or moved.
- At 1440 and 390 px, light and dark: 22 files, a damaged and a transparent picture, a file name of 180 characters, a customer's name of 57.

## What was left?
- Cancel in the file chooser closes the whole task page (a panel-wide fault of file inputs in drawers): issue #17590.
- A description the store refuses loses the words typed: issue #17591.
- The channel's own "Ask for approval" form does not read `unsent` yet.

Tests: `tests/workspace_task_approval_test.php`.

Related: docs/memory/workspace/board-cards-hunt.md, docs/memory/workspace/task-page-hunt.md, docs/memory/workspace/approval-guests-agents-hunt.md
