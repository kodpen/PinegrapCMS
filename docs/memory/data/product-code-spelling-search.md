---
name: product-code-spelling-search
description: A product code is found however its dashes, slashes, dots and blanks are typed ("AB12003" finds AB-1200/3): which columns, which words count as a code, which searches have it and which not yet
module: list_paging
---

## How is a typed code compared?
- `pg_list_search_where()` adds, for a column that holds product codes, the column without its signs `LIKE` the typed word without its signs. `pg_list_search_code($term)` gives the word, `pg_list_search_code_sql($column, $charset)` the SQL (nested `REPLACE()`, İ and ı folded too).
- Code columns: `products.name` (Product ID / SKU), `products.gtin`, `products.mpn`; `products.keywords` with its blanks and commas kept, so "conta, AB-1200/3" stays two words. The full column name decides, so a query with an alias has to ask the two functions itself.
- It only adds matches; the plain `LIKE` stays.

## Which typed words are a code?
- Letters, digits, blanks and `- / . _ , : + ( )` only, at least one digit, and three characters or more; five or more without a letter ("1200" would match across the dashes of unrelated codes). An amount (1.234,50 or 12.500) is no code: the Products list reads it as a price.
- A zero typed as the letter O is not guessed.

## Which searches have it?
- The site search (classic page and widget), the shop's search box, the Products list, Stock Moves, the panel search (Ctrl+K), the Workspace's # list, the product picker (`pg_picker_product_matches()`).

## Which function must a new product search ask?
- One shared condition in `includes/fn/list_paging.php`, which knows the code columns (ID / SKU, MPN, GTIN, Search Keywords), the barcodes and who may search each; a search writes no `LIKE` of its own (#19411, #19412).

## What did a person see before?
- A part "AB-1200/3" was found by exactly that spelling only: "AB1200/3", "ab1200 3" and "AB12003" found nothing on the site or in the panel.

## What does it cost?
- 20,700 rows on a sandbox: 11 ms for the code column, 67 ms for keywords of 160 characters.

## How is a part's successor found by the old code?
- Put the old code in the new part's Search Keywords: the shop and the site search then find it in any spelling, also while the old part is off sale.

Tests: `tests/product_code_spelling_search_test.php`.

Related: docs/memory/data/catalog-search-turkish-i.md, docs/memory/ui/list-search-phone-number.md, docs/memory/commerce/spare-parts-shop-hunt.md
