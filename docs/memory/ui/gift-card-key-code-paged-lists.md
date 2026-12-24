---
name: gift-card-key-code-paged-lists
description: Gift Cards and Key Codes are read by the server 100 rows at a time (list_table_rows): their sources, what the search finds in SQL, their sorts, who gets a full code
---

## Why are Gift Cards and Key Codes not printed whole?
- Both were in browser mode (`pg_list_table_printed()`), meant for small lists: 50,000 rows made a page of 91 and 102 MB (issue #19896). They are server lists of the list table driver now, as Products is.

## Where are their sources?
- `pg_gift_card_list_source()` (`includes/fn/gift_card_list.php`) and `pg_key_code_list_source()` (`includes/fn/key_code_list.php`), named in `pg_list_table_definitions()`. Each is the screen's gate: role below 3 or `manage_ecommerce`, else null and the rows action answers 403.
- A row's cells are built by the same function as in the quick edit answer (`pg_gift_card_list_row_cells()`, `pg_key_code_list_row_cells()`), so a batch shows a code to whom the screen shows it and to nobody else.

Related: docs/memory/ui/list-table-driver.md, docs/memory/ui/list-table-commerce-lists.md, docs/memory/ui/server-paged-lists.md
