---
name: waybills-addresses-duplicate-paged-lists
description: Delivery Notes, All Verified Shipping Addresses and Duplicate Products are read by the server 100 rows at a time: sources, search, sorts, how the products chosen to copy are kept
module: erp_waybill_list, verified_shipping_address_list, duplicate_product_list
---

## Why are these three lists not printed whole?
- With 20,000 to 30,000 rows the page grew to 30 to 43 MB and took a minute to open or never did (issues #21386, #21387, #21388, PR #21413). They are server lists of the list table driver, as Gift Cards and Products are: 0.4 to 0.6 s and about 0.35 MB at any size.

## Where are their sources?
- `pg_erp_waybill_list_source()` (`includes/fn/erp_waybill_list.php`; the gate is the Accounts list's, `pg_erp_account_list_allowed()`), `pg_verified_address_list_source()` (`includes/fn/verified_shipping_address_list.php`) and `pg_duplicate_product_list_source()` (`includes/fn/duplicate_product_list.php`), both behind `pg_commerce_list_allowed()`. All in `pg_list_table_definitions()`.
- What narrows the list travels in its parameters: the status (`filter`), the state (`state_id`), the view (`filter`, the Products screen's, kept in its session; a view this list does not know shows every product).
- A delivery note's number link carries `send_to` written from the filter, not `REQUEST_URL`: a later batch is asked from `api.php`.
- The status pill has an SQL twin, `pg_erp_waybill_list_state_sql()`: filter, sort and search read it. A new state goes into it, `pg_erp_waybill_list_states()` and the row; the test compares it with the PHP functions.

## How does a choice in Duplicate Products hold while rows load?
- The driver keeps the selection by product id, not by row: scrolling, a search or a sort leaves it. The form posts one field, `selection` (JSON), read by `pg_duplicate_product_list_selected_ids()`.
- Products picked one by one are copied as picked, also when the view no longer holds one; a binned one is refused by name as before.
- "Select all" is the view and the search, less the rows left out, up to the highest id counted: a product made meanwhile is not copied. More than 10,000 are refused with the limit named.
- Before, each product was a `products[]` field, and PHP drops the fields past `max_input_vars` (1,000 by default) without a word.

## How are they sorted and searched?
- A text column sorts by `pg_commerce_list_text_sort_sql()` (`commerce_list.php`): a number at the front as a number, the Turkish alphabet on a Turkish panel, as the browser sorted. Left: a number inside a text sorts by its digits ("SKU-100" before "SKU-25"). Rows alike come newest first.
- A label sort of a joined column wraps it, `pg_list_label_order("COALESCE(countries.code, '')", …)`: MariaDB takes `FIELD(NULL, …)` compared in WHERE to be false, reads the LEFT JOIN as an inner one, and the rows without a match are missing from the second batch on.
- The search finds what the cells show, hidden columns too, except relative times ("3 hours ago") and "No Image".
- No index: at these sizes a batch takes at most 135 ms and a search 200 ms (MariaDB 10.11, sandbox).

Tests: `tests/three_paged_lists_test.php`.

Related: docs/memory/ui/gift-card-key-code-paged-lists.md, docs/memory/ui/list-table-driver.md, docs/memory/ui/server-paged-lists.md
