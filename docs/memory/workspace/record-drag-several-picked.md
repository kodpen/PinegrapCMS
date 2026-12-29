---
name: record-drag-several-picked
description: Several picked rows, files or messages dragged together put all their record tags in the writing box, at most 10 at a time (LIMIT in workspace_ref_drag.js), one notice for the rest (#22640)
module: assistant_panel
---

## What arrives when one of several picked records is dragged onto a writing box?
- The tags of all the picked ones that carry a tag, in the order of the list. A row that is not among the picked goes in alone, and the picking stays as it was (`workflow/decisions-made-product-428.md`).
- The same in the Assistant column, a Workspace talk and a channel's box. A tag already in the box is not put in twice, a single row's too. One Ctrl+Z takes the whole drop back.

## How many at most?
- 10 records at a time: `LIMIT` in `assets/js/workspace_ref_drag.js`, the only place of the figure (the notice reads it from there).

## What does the notice say?
- One warning toast (`as_left`): "Left out: 1. A box takes 10 records at a time." It counts the picked past the tenth, the picked with no tag (a folder) and the picked rows of a list that are not on the page ("Select all" of a long list). A tag left out because the box holds it already is not counted.

## How does a list say what is picked?
- An element around its rows has `pgRefPicked(row)`: `{refs: [{token, label, icon}], count}`, or null for a row not among the picked. Set by `pg_list_table.js` (every driver list), `view_folders.php` (`#explorer_content`) and `workspace.js` (`markSelectable()`, messages being chosen). A new list with a selection of its own sets the same.
- `carried(row)` asks the nearest one at `dragstart`; `gather(refs, count, first)` cuts at the limit.

## What does the drag hold?
- `application/x-pg-ref` is still one record's JSON, the pressed row's `{token, label, icon}`, with `refs` and `left` beside it: a page open since before the change reads one record from it as before.

## What about the menus?
- The File Manager's right-click menu acts on the picking: with several picked "Ask the assistant" carries them all. A list row's own menu carries its row alone.

## Where does a drop on a chip go?
- After the chip (`caretAt()`): a chip is sent as its own tag, so a record put inside it was lost on sending.

## How was it checked?
- `tests/record_drag_hunt_test.php`, `tests/workspace_ref_drag_test.php`, `tests/list_row_ref_test.php`; Chromium on a sandbox: Products and the File Manager with 2, 11 and a row outside the picking, a picked folder, moves onto a folder. Not tried: Firefox, Safari.

Related: docs/memory/workspace/record-drag-into-talk.md, docs/memory/workspace/record-drag-from-file-manager.md
