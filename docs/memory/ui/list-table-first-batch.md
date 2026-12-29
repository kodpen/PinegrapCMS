---
name: list-table-first-batch
description: A list's first batch is read before it is counted, and counted only when there is a next one; a search with no result reads the list once
module: list_table
---

## When is a list counted?
- With its first batch, and only when that batch has a next one. Else the batch is the whole list: the total is its number of ids, `newest` its highest id (`pg_list_table_count_read()`), both as the count's query would answer them.
- The same in all three readers of `list_table.php`: one FROM (`pg_list_table_page()`), a source with `joins` (`pg_list_table_joined_page()`), one read as `branches` (`pg_list_table_branch_page()`).
- `counted`, the moment a whole-list selection goes up to, is taken before the first query, so a row made between the two reads is never selected unseen (`list-table-select-all.md`).
- Commerce › Orders opens through its own reader (`pg_order_list_first_page()`), which gets its count from the figures; a search in it goes through `pg_list_table_page()`.

## Why?
- The count came first and the rows were read whatever it said. A search looks into every row, so one that found nothing cost two whole reads: 2.7 s on a shop with 50,000 orders (#23019).
- Measured on a sandbox, 50,000 made-up orders of one year (MariaDB, median of three): a search with no result 1.36 s before and 0.77 s after; one with 25 results 1.37 s and 0.72 s; one with 2,776 results 0.72 s and 0.64 s (counted as before); no search 0.04 s both.

## How was it verified?
- `tests/list_table_first_batch_test.php` (SQLite, one FROM and branches): the queries asked, the total, `newest`, a failed query.
- The first batch of 23 lists, with no word, a word nobody has and a common one, by 1 and by 100 rows: the same rows, total and `newest` before and after.

Related: docs/memory/ui/list-table-driver.md, docs/memory/ui/list-table-branches.md
