---
name: short-link-list-paging
description: The Short Links list is read by the server 100 rows at a time (list_table_rows): its source, what the search finds in SQL, how each column sorts, what still covers every link
module: short_link_list
---

## Why is the Short Links list not printed whole?
- It was in browser mode, meant for small lists. An import makes a redirect for every old address: 3,200 links were a page of 5.3 MB, 10 s until open, and 20,000 links 32 MB and 70 s (issue #21076, PR #21080). It is a server list of the list table driver now: 350 KB and 0.7 to 0.8 s at either size.

## Where is its source?
- `pg_short_link_list_source()` (`includes/fn/short_link_list.php`), named in `pg_list_table_definitions()`. It is the screen's gate too (role 2 and below); for anyone else it is null and the rows and export actions answer 403.
- The driver's query reads ids from `short_links` alone; `pg_short_link_list_sql($ids)` then reads the batch and `pg_short_link_list_cells()` draws it, the same cells the quick edit answers with.
- `pg_short_link_list_sql(array())` reads no link. `pg_short_link_list_where()` is the list's condition: no guest's way in, nothing from the Recycle Bin.

## What does the search find?
- What the cells show, over every link: the name (a one-time link by its first characters), page, destination, tracking code, users, and the words Destination Type, Wildcard, Redirect 301/302, IN RECYCLE BIN and the line under a name (Expired on, Valid until, One-time).
- A page or file in the Recycle Bin is found by the name it had, never by `pgbin_`. I, İ, ı and i find each other on every panel.
- Not found any more: a relative time ("3 days ago", "by"), a clock time and a weekday of Created. The day behind them is ("Feb 28 2026"). 52 of 54 words found the same links as the browser search; the two others were "ago" and a year.

## How is it sorted, and is an index needed?
- `pg_short_link_list_sort_sql()`: every heading but Visit. The sort menu holds the four it always had; a heading outside it is not kept after a reload, as before.
- Destination sorts by its first 100 letters. How it answers sorts by the status given, so a link that closes counts as 302.
- No index: at 20,000 links the first batch takes 40 ms by Last Modified (its key) and 65 to 77 ms by any other column, a search 95 to 170 ms (MariaDB 10.11).

## What covers every link, not the rows loaded?
- Search, sort, the count beside the title, Select all, Export this view to Excel (100,000 rows at most, 20,000 before), Export and Export to Excel.
- "Apply to N selected rows" of quick edit takes the loaded rows, as on every server list.

## What stays the cost of the screen?
- The quick edit's choices (pages, product groups, products) are read for each batch and printed once: 5,000 products add 70 to 90 ms and 310 KB, as they did before.

Related: docs/memory/ui/server-paged-lists.md, docs/memory/ui/list-table-quick-edit-short-links.md, docs/memory/ui/gift-card-key-code-paged-lists.md
