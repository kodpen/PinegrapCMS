---
name: erp-stock-list-paging
description: ERP > Stock and cost reads its products a page at a time; the total value under the list stays over every product of the view: source, figures, sort, search, seconds before and after
module: erp_stock_list
---

## How does Stock and cost load its products?
- The rows come from the server 100 at a time, as in ERP > Accounts: `pg_erp_stock_list_source()` (`includes/fn/erp_stock_list.php`, in `pg_list_table_definitions()`) serves `erp_stock.php`, the next batches and the Excel file. The gate is the Accounts list's, `pg_erp_account_list_allowed()`; the read-only accountant reads.
- Before, every costed product was a row of the page: 20,000 took 38 seconds to open (#21491).
- `erp_stock_costed_products()` still reads all of them, for the accountant's pack.

## Where does the total value come from?
- `pg_erp_stock_list_figures()`: one query over every costed product, whatever the list shows, has read or is searched for. The number of products, the units closed to sale and the products with units at a supplier come from the same query.
- A cost can be finer than a hundredth: each product's units are multiplied and rounded to the hundredth once (`erp_stock_worth()`), those amounts are added up and the sum is made whole once (`erp_stock_worth_whole()`). Adding the rows' own whole amounts gives another total in a currency without decimals.
- `pg_erp_stock_list_worth_sql()` is the SQL twin of `erp_stock_worth()`; change both together. It takes the cost from `pg_stock_cost_sql()`, the rows read both columns (`pg_stock_cost_columns()`) and write it with `erp_stock_cost_text()`. The test compares them product by product.

## What narrows it, and what is sorted and searched?
- `?show=supplier` travels as the list's parameter `show`. `?product_id=` narrows the movements below, never the list.
- Closed to sale, Value for sale and Value closed to sale are columns only while a costed product has such units; every batch asks (`pg_erp_stock_list_has_closed()`).
- A product whose stock is not tracked sorts as -1, before an empty shelf, as it did in the browser. Rows alike come in the order of their ids. The name sorts plainly, not by `pg_commerce_list_text_sort_sql()` as in Delivery Notes: that would reorder the Excel file, which was to stay as it was.
- The search box is new: name, code, the figures and the day as they are written, "Stock not tracked", "At the supplier".

## What did it cost before and after?
- Sandbox, 19,583 costed products, 128 MB buffer pool, 1440 px. The page 21.7 MB, now 0.29 MB; elements 284,754, now 2,818; usable after 38 s, now 0.6 s.
- The server's answer: MariaDB 10.11 0.84 s, now 0.19 s; MySQL 8.0 0.88 s, now 0.25 s. A next batch takes 36 to 215 ms, a search 46 to 625 ms (the longest look for a figure while a location is closed to sale). No index is missing.

Tests: `tests/erp_stock_list_test.php`.

Related: docs/memory/erp/erp-paged-account-list.md, docs/memory/erp/erp-stock-overview.md, docs/memory/ui/list-table-driver.md
