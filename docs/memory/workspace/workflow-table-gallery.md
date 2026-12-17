---
name: workflow-table-gallery
description: Gallery view of a Data table (#15700): rows as the Board's cards in a wrapping grid, a cover from the file a record link column holds, three value lines; a card opens the row drawer
---

## Where is the gallery, and what draws it?
- `workspace_wtables.php?id=N&view=gallery&by=COL[&from=OFFSET]`. "Gallery" is in the head's view switch for every table with a column (so a table always has at least Table and Gallery).
- Server-drawn by `includes/workspace/wtable_gallery.php` with the Board's card classes (`.ws-cb-card`, `.ws-cb-cover`, `.ws-cb-title`, `.ws-cb-sub`) in a CSS grid of cards at least 14 rem wide, one column on a phone (`ws_wtable_gallery_style()`).
- The card header holds the rows count ("N of M rows" under a filter) and, with more than one cover column, a "Picture column" segment.

## Where does a card's cover come from?
- Data tables have no file column: the cover column is a Record link column that may hold a file (its kinds name `file`, or name none; `ws_wtable_gallery_cover_columns()`). `by` not such a column → the first one; none → no covers.
- The cover is the file that column links, when it is a picture still in Files that the reader may open, as its card-sized copy: `ws_wtable_gallery_covers()` reads it through the task covers' `ws_task_files_read()` and `ws_task_cover_choice()`. A link to anything else, or a file the reader may not open, gives no cover.

## What does a card show?
- `ws_wtable_gallery_card()`: `#n`, the title (the first filled text cell, else "Row n"), then the first three columns but the title's and the cover's as "Name: value" lines, an empty value as "—", so the cards line up. A failed formula shows `#CODE`.

## Which rows, and how is it paged?
- Every row, the query bar's filter and sort applied, 100 cards a page (`WS_WTABLE_GALLERY_CARDS`), "First page" and "Next page" under the cards (`from` an offset). Lookups are filled for the page's rows.
- A writer's card links to the row drawer (`&row=M#ws-wt-row-form`); a reader's card is not a link. `ws_wtable_grid_back_qs()` keeps `view=gallery`, `by` and `from`, so a save comes back to the same page; the filter box keeps the view.

## What pins it?
- `tests/workspace_wtable_gallery_test.php`.
