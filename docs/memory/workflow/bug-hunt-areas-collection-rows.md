---
name: bug-hunt-areas-collection-rows
description: Bug hunt of collection rows (2026-12-05): the Record rows list, writer, site form, delete and History, outside writes; three fixes, what read clean, what is left
---

## Which area was it?
- The collection "Record rows" field: `includes/fn/collection_rows.php` and `assets/js/pg_collection_rows.js` (the list on the record page, the writer, the panel and site form editor, delete with the record, History load and restore, the API and Workspace check). Start file: `designer/collection-rows.md`.

## What was fixed?
- A required rows field blocked Add Submitted Form: the screen's own required check read the field id, which the editor never posts, so every complete save was refused; Edit asked for no row. `pg_coll_rows_screen_check()` takes that mark back and asks one row from the rows the record will hold (`pg_coll_rows_screen_refusal()`).
- A row's text box or plain text area skipped its field's Maximum length and validation pattern, on the panel and on a site form (a visitor's rows too). `pg_coll_rows_text_error()` checks both; a value an existing row already holds stays.
- An unchanged row whose check box group was empty was written again on every save of its parent (its Last modified moved): the stored "no value row" never matched the posted empty list (`pg_coll_rows_same_values()`).

## What was read and found clean?
- The spec and its refusals, `pg_coll_rows_codes()`, the writer's order of writes and its undo, the foreign-code and repeat refusals, the 100-row and 256 KB bounds, the site check blanking the field's own value, office use only on both screens, the list SQL and its order, `pg_coll_rows_shown_value()`, the held-code check of outside writes, delete with the record and its count, revision keep and restore, the editor script's move, drag, remove and refusal marks.

## What is left?
- A refused save for later (panel or site "save") draws its row refusals again as a complete save would, so an empty required cell is marked too: `pg_coll_rows_posted_back()` and `pg_coll_rows_site_editor()` do not know which button was pressed, and the session may hold an older button. Not changed.
- A revision taken before the rows field existed holds no list for it; Load and the API restore then remove every row, as they clear any other field the revision does not hold. A behaviour question, not changed.
