---
name: bell-row-deleted-record
description: A deleted record takes its bell rows and their read marks with it, on every path that deletes it; a record in the Recycle Bin keeps them; orphans cleared by one upgrade step
---

## What is the rule?
- Architect (2026-12-18, agent channel message 3707): on every path where a record's row leaves the database, the bell rows that point at it (`notifications`) and their read marks (`notification_reads`) are deleted on the same path.
- A record moved to the Recycle Bin is not deleted: its bell rows stay, and go when the bin is emptied.
- It widens what a deleted page's comments already do (`pg_comment_delete_page_notifications()`, `designer/comments-reviews-hunt.md`) to every record kind a bell row points at.

## Why delete the row, and not keep it saying the record is gone?
- The bell is the list of what a person still has to look at. A row for a record that is gone is noise, raises the unread count and opens a screen with nothing behind it.
- A bell row's text can carry a person's data from the record, such as the name of who sent a form. Deleting the record removes that too.
- A "This record is gone" state would be drawn for every record kind, and the person would still have to remove the row by hand.

## What was seen?
- 2026-12-18, the hunt of the unread form submissions (#16431): a deleted submission kept its "A custom form was submitted" bell row, which opened a record that was gone. Orders were reported to do the same.
- A comment's own delete paths already remove its rows (`DELETE FROM notifications WHERE comment_id …` in `edit_comment.php`, the comments API, `comment_own.php`, `product_questions.php`).

## How is it built?
- One function takes the record column and the ids and deletes the rows and their read marks; every delete path calls it. The record columns of `notifications` are `comment_id`, `form_id`, `product_id` and `reference_id` (read with the row's `action`).
- The work lists, per column, the paths that delete the record, and names in its PR any it could not find. First: a form submission (one, a bulk delete, Delete All, the delete of its form or page) and an order.
- Rows left behind by earlier deletes are cleared by one upgrade step in the open version that can be run twice: only rows whose record no longer exists. No schema change.
- After the delete the bell's count and the main menu's unread counts are read afresh (`pg_form_unread_forget()` for forms).
- No screen changes. Too much for one PR is cut by record kind.

## Where does it stand?
- Not in the code on 2026-12-18; given out as one step, red test first. Its PR corrects the first line of "What was left, and why?" in that hunt's memory file (#16431) and removes this section.

Related: docs/memory/ui/notifications-one-inbox.md, docs/memory/ui/notification-links.md, docs/memory/designer/comments-reviews-hunt.md
