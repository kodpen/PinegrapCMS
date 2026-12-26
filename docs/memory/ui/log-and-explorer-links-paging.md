---
name: log-and-explorer-links-paging
description: The 404 Log reads its rows by the page; the File Manager draws a long listing in portions of 200: how, what new code there must keep, the figures (#21095, #21094)
module: list_table, not_found_log
---

## How does the 404 Log read its rows?
- As a server list of the driver (`pg_not_found_log_list_source()`, `includes/fn/not_found_log_list.php`): 100 rows, then batches. What answers an address (`pg_not_found_log_answers()`) is asked for the batch only. Before #21102 it printed the first 1,000 and a heading sorted those.
- `pg_not_found_log_condition()` gives the filter with `?` placeholders; `pg_not_found_log_where()` is the same with the values written in (the figures above the list, the dashboard card).

## How does the File Manager open 20,000 links?
- The server still sends every item: the selection, "Select all", search, filters, sort and the counts work on `state.ordered` in the browser and so cover what is not drawn. Only the drawing is in portions (`view_folders.php`: `DRAW_ITEMS` 200, `drawMore()`, `drawAround()`), in every view of the screen: folders, the catalog, backups, the bin.
- The page holds one unbroken part of the listing, `state.drawnFrom` to `state.drawnTo`. Scrolling near an end adds 200 there. A jump (End, a typed letter, the name of a link just made) replaces the part with the one around its target, so End does not draw the listing.
- A redraw of the same listing keeps the part and the scroll; another listing, search, order or view opens at its top.
- The rubber band measures rows added while it is out (`marqueeGrown()`).
- The rows of a long listing are sent by column and put together by the screen (`explorer-long-list-answer.md`).

## What must new code in the File Manager keep?
- An item's element is asked with `drawnElement(item)` (its name with `drawnNameElement()`), never with `querySelector()`: the item may not be in the page. What is selected or counted is read from `state`, never from `.explorer-item` elements.
- The browser's own find (Ctrl+F) sees only the drawn part; the search box sees all.

## What are the figures?
- Sandbox, 1440 px, before and after: 404 Log with 20,000 addresses 3.2 s and 0.5 s, 2.1 MB and 0.35 MB; Short Links with 3,200 2.1 s and 0.6 s, with 20,000 7.4 s and 1.2 s (18 MB and 7.7 MB, before the rows were sent by column); a folder with 5,000 files 1.5 s and 0.7 s; the Recycle Bin with 4,000 links as a list 4.4 s and 0.5 s.
- Left: of the 1.2 s with 20,000 links most is the answer itself; reading it by the page would need the selection and every bulk action to work by condition.

Tests: `tests/explorer_long_listing_test.php`, `tests/not_found_log_list_test.php`.

Related: docs/memory/ui/explorer-long-list-answer.md, docs/memory/ui/list-table-driver.md, docs/memory/platform/not-found-log-screen.md
