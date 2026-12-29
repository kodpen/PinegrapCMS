---
name: product-code-spelling-search
description: The one product search every box asks (pg_product_search_columns()): ID / SKU, name, MPN, GTIN, barcode, however the code's dashes and blanks are typed; what a visitor finds, UPC, cost
module: list_paging, isbn
---

## Which function must a product search ask?
- One of these in `includes/fn/list_paging.php`; a search never writes a `LIKE` on `products.name` of its own. `tests/product_search_doors_test.php` lists every search and fails on a new one that does.
- A list with a `'search' => array('columns' => …)`: `pg_product_search_columns()`.
- A query built as text: `pg_product_search_sql($query, 'p')`, `'p'` being its name for the products table; a short list sorts by `pg_product_search_order_sql()` first, so the product a code names stands above parts of other codes.
- A scan or a code that must be one product: `pg_product_search_whole_sql()`, the whole code, never a part of one (the till, `local_sale_find_product()`; the stock screens, Pack and the stock count through `pg_whole_code_product()`).
- A public search: `pg_product_search_columns('site')` and `('options')`, inside the caller's own rules for what a visitor sees.

## What does it look in?
- Panel, ERP, API, assistant: ID / SKU (`products.name`), name (`short_description`), MPN, GTIN, `product_barcodes`.
- Visitors (site search, the shop's box): their text columns, MPN, GTIN, the brand (a book's publisher, PR #20480) and the labels of the attribute options, so "TE540" finds the part with the option "Bosch TE-540". Never the barcodes: they are the shop's own.
- A product switched off, in the Recycle Bin, in no group or in a closed group stays unfound by its codes too: the condition is only added beside the others.

## Are the words found in another order?
- Yes ("kapak büyük" finds "Kapak Contası Büyük"): the whole text first, then products that hold every word, each in any of the columns (`pg_product_search_where()`, two to eight words, none in quotes). Architect (2026-12-24): it only adds results below. `pg_product_search_rank_sql()` puts them last; a sort the visitor chose stays. The till's Enter does not read words.

## How is a typed code compared?
- As typed, and without its signs: `pg_list_search_code($term)` gives the word, `pg_list_search_code_sql($column, $charset, $as)` the column (nested `REPLACE()`; `$as` names the code column when the query writes it `p.mpn`).
- `products.keywords` and option labels keep blanks and commas, so "conta, AB-1200/3" stays two words.
- A code: letters of any script, digits, blanks and `- / . _ , : + ( )`, at least one digit, three characters or more; five without a letter. An amount (1.234,50 or 12.500) is none: the Products list reads it as a price. The letter O for a zero is not guessed.
- GTIN and barcode: a UPC is the EAN with a 0 in front, so the zeros before 12 to 14 digits do not count. Four digits are looked for at the number's end, fewer only as the whole number: "500" stands in half of all barcodes.
- A book is found by either of its numbers, in every box, at the till and in a pasted list: a ten-digit ISBN (last sign an X, too) and the 978 number of its bars are twins by their check digits (`pg_isbn_twin()`, `includes/fn/isbn.php`, #23389); a 979 number has no twin.

## What does it cost?
- 20,000 products and barcodes, MariaDB 10.11: the panel boxes 19 to 72 ms for a word, 40 to 220 ms for a code or several words; the site search 347 to 713 ms, 1.2 s for five common words. No index was added.

## Which searches are left out?
- The Orders list's product filter (orders by what was sold), lists that search their printed rows in the browser (`ERP > Stock Plan`), importers and marketplace orders, which match an exact code.

## How is a part's successor found by the old code?
- Put the old code in the new part's Search Keywords: the shop and the site search then find it in any spelling, also while the old part is off sale.

Tests: `tests/product_search_doors_test.php`, `tests/product_code_spelling_search_test.php`, `tests/isbn_search_test.php`.

Related: docs/memory/data/catalog-search-turkish-i.md, docs/memory/ui/list-search-phone-number.md, docs/memory/commerce/spare-parts-shop-hunt.md
