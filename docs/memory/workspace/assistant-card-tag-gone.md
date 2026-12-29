---
name: assistant-card-tag-gone
description: A proposed task whose tagged record, label or blocking task was deleted, or its label archived, is made without it; the card says so before the press and after it (#22844, #22876, #23036)
module: assistant_panel
---

## What happens to a proposed task whose tagged record was deleted for good?
- Apply makes the task without that tag. The card says before the press "Deleted or archived since this was proposed, so Apply leaves it out: Product “Cup”", on a card of one change, on a step of a chain and on a card of many tasks; after the press the applied card (and the answer to the press, the API's too) says that the tag was left out; a decision that may name the task says it by its kind.
- Before, the whole task was refused with "The record product:229 could not be found." and lost (issue #22844).
- `includes/workspace/change_gone.php`: `ws_change_tags_gone()` says which are gone, `ws_change_tags_told()` puts the sentence on the cards, `ws_change_tags_left()` takes them out as the change is laid (`ws_change_apply_record_check()`), so the API's dry run, a chain, "Try again from here" and "Approve all" follow.
- A change to a task that is there: only a tag it adds is looked at. When that tag was all the change did, a card of one change offers Dismiss alone and says why.
- What was left out stays with the applied change (`tags_out` and its `tag_names`, on the first field): `ws_change_tags_told()` writes the note of the applied card from it. The panel's talk and the channel's script show no `warnings` of a press, so the card is where it is read (tried 2026-12-28).

## When is a tag gone?
- The tag resolves to a deleted record and its row is not there any more. A row in the Recycle Bin, a module switched off or a read that failed are not "gone". A deleted message is.
- A record the person may not see stays a refusal, which names the kind and, of several tags, its place, never `product:229`: `ws_task_whole_refs_refusal()`.

## Which name does the sentence give?
- `ws_change_tags_named()` keeps the names with the proposal (`tag_names` beside the field), only of products, product groups, offers, pages and calendar events: a contact's, an account's, a file's or a form's name could outlive the erasure of a person. The others are said by their kind.
- Only the person who asked reads the name, while they hold the right to the kind; everybody else reads the kind. The API gives `tag_names` to nobody.

## A tag inside a text (a description, a checklist line, a note)?
- It never cost the record: it is written and shows as "Deleted record".

## A label or a "blocked by" task that was deleted?
- The same functions: `labels` and `blocked_by` are read as `labels:5` and `blocked_by:71` (`ws_change_tags_of()`), gone when their row is. A label is said by its name if the asker may read it, a task by its number, never its title.
- They are taken out before the comparison that says "The record changed after …" in `ws_change_apply_record_check()`: a deleted id reads there as a changed record. Before, that refused the whole new task (issue #22876).
- An archived label counts as gone (`archived_at` over 0): no screen deletes a label, so archiving is how one goes. Before, Apply ended the whole card with "An archived label cannot be put on a task." (issue #23036). Taken out of the archive before the press, it goes on the task again. A change to a task that carries the archived label keeps it; only one put on anew is left out.
- One sentence says "deleted or archived" for every kind: the change keeps which tags were left out, not why.
- Not covered: the people (`assignees`) and the other fields of the kind `ids`, of a task or of any other record.

Tests: `tests/workspace_change_tag_gone_test.php`.

Related: docs/memory/workspace/assistant-card-record-gone.md, docs/memory/workspace/workspace-record-changes.md
