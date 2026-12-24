---
name: gift-card-key-code-paged-lists
description: Gift Cards and Key Codes are read by the server 100 rows at a time (list_table_rows): their sources, what the search finds in SQL, their sorts, who gets a full code
module: gift_card_list, key_code_list
---

## Why are Gift Cards and Key Codes not printed whole?
- Both were in browser mode (`pg_list_table_printed()`), meant for small lists: 50,000 rows made a page of 91 and 102 MB and passed 128 MB of memory (issue #19896, PR #19903). They are server lists of the list table driver now, as Products is: about 360 KB and 4 MB of memory at any size.

## Where are their sources?
- `pg_gift_card_list_source()` (`includes/fn/gift_card_list.php`) and `pg_key_code_list_source()` (`includes/fn/key_code_list.php`), named in `pg_list_table_definitions()`. Each is the screen's gate (`pg_commerce_list_allowed()`): role below 3 or `manage_ecommerce`, else null and the rows and export actions answer 403.
- The driver's query reads only ids from the one table; `pg_commerce_list_records()` then reads the batch's records with the quick edit's own SQL. The cells come from the quick edit's row functions (`pg_gift_card_list_row_cells()`, `pg_key_code_list_row_cells()`), so a batch shows a code to whom the screen shows it and to nobody else.
- The gift card balances above the list are one SUM query, not a walk over the rows.

## What does the search find?
- What the browser search found: a code with or without its dashes (`pg_gift_card_list_code_term()`), names, notes, users, the status words as shown, amounts and dates as printed (`pg_commerce_list_amount_search()`, `pg_commerce_list_day_search()`, `pg_commerce_list_moment_search()`: site's date order, month and day names of the panel's language).
- I, İ, ı and i find each other on every panel (`pg_commerce_list_letter_i_search()`), not only on a Turkish one: the old browser search did so.
- Not found: the relative time ("3 hours ago") and the word "by" in Created and Last Modified. The day behind them is.

## How are they sorted, and is an index needed?
- `pg_gift_card_list_sort_sql()`, `pg_key_code_list_sort_sql()`; the keys are the screen's sort codes. Notes sort by their first 100 letters. A key code's offer message is a subquery that picks the offer the row shows.
- No index: at 200,000 rows every sort answers in 35 to 175 ms for the first batch, a search in up to 1 s a word.

## What does "Apply to N selected rows" change?
- Only the rows loaded on the page, as on every server list (`ui/list-table-quick-edit.md`); the button names that number. The whole selection counts for the export of the view.

Related: docs/memory/ui/list-table-driver.md, docs/memory/ui/list-table-commerce-lists.md, docs/memory/ui/server-paged-lists.md
