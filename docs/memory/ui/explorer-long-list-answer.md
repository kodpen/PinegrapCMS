---
name: explorer-long-list-answer
description: What the File Manager sends for a long listing: rows by column, the visits (Impact) asked apart, what is read once for a list, the figures (#21390, #21391)
module: designer, core, forms
---

## How do Files and Pages open with fifty thousand rows?
- Every row still reaches the browser, so search, sort, filters, counts, "Select all" and drag work as before (`log-and-explorer-links-paging.md`). The rows are sent by column, not one by one: `pg_explorer_rows_packed()` (`includes/explorer/handle_short_links.php`), put together by `unpackRows()` (`view_folders.php`). The answer is a fifth to a sixth as long.
- A column is sent as one value for all rows, as a list, or as the different values and each row's place among them. `url`, `edit_url` and `modified` are written around the row's own name, id and times.
- A value nearly every row shares (one row in twenty at most differs) goes out once, with the other rows by their place (`{all, but}`, `pg_explorer_rows_column_but()`): the badge's two columns cost next to nothing in Files.
- Nothing is lost: types and column order stay. Rows with different columns (the Recycle Bin) go out whole.
- Only a request with `rows_packed` gets this. Without it the answer is what it was, byte for byte.
- Why not in parts: the search, the sort, the filters, "Select all" and every bulk action would have to work by condition on the server.

## Where do the visits (Impact) of the pages come from?
- A listing of up to 200 pages has them in its answer, read for those pages (`pg_seo_traffic_views('page', …)`).
- In a longer one each page says `visits_wait`. The screen draws "…" where Impact stands and asks for what is drawn (`askPageVisits()`, `explorer_list` with `page_visits`: ids, 500 at most). Sorted by Impact it asks once for `all`, and the order follows when they arrive.
- The answer leaves out pages in folders the person does not see.
- New code that draws Impact uses `impactCellHtml()`, and calls `askPageVisits()` after it.

## What must a row's builder not do?
- Ask the database per row. `pg_explorer_page_payload()` asked for the drafts folder of every page on a site without one: `pg_page_draft_folder_id()` keeps "none" for the request, until a call creates the folder. `pg_explorer_file_payload()` asked for every presentation whether the ERP module keeps it: `pg_explorer_erp_presentations()` reads them once.
- Translate the same words per row. Two thirds of the time went into the month and day names of two dates a row; `pg_date_names()` and `pg_short_month_names()` (`core.php`) keep them by language, and every list that writes times gains.

## What are the figures?
- Sandbox (PHP 8.6, MariaDB), 49,004 pages, 58,805 files, 1.5 M rows of visits in 30 days, before and after. Open in the browser at 1440 px: Pages 8.9 and 2.0 s, Files 4.9 and 2.1 s; at 390 px 8.8 and 1.8 s, 4.9 and 2.0 s.
- The answer: Pages 7.2 and 1.2 s, 44.1 and 7.5 MB, 49,048 and 45 queries; Files 3.8 and 1.3 s, 47.8 and 9.4 MB, 9,607 and 41 queries (9,566 presentations).
- Visits of 200 pages 0.2 s, of every page 1.0 s.
- MySQL 8.0.46 with the same data, before and after: the answer of Pages 39 and 1.2 s, of a folder with 83 pages 36 and 0.1 s, of Files 4.4 and 1.6 s.

Tests: `tests/explorer_long_listing_test.php`.

Related: docs/memory/ui/log-and-explorer-links-paging.md, docs/memory/ui/explorer-details-rows.md
