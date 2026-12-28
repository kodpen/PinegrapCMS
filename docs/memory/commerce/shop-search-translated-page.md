---
name: shop-search-translated-page
description: Catalog widget search on a page served in another language: it finds the words the page shows, beside the source's words and codes; which texts, out of date translations, cost
module: widgets_catalog, translate
---

## Which words does the shop's search find on a translated page?
- The words the page shows, and the source's words and codes as before (#19932). Symptom: a buyer read "Schuhe" on the card, typed it and got "no results".
- Each typed word may stand in either language, so "Bosch Schuhe" finds a brand of the source with a translated name.
- Found by: a product's Product Name, descriptions, details, Search Keywords and meta description, a product group card's two names, the labels of attribute options. Those are the source search's own fields: a title or an out of stock message finds nothing.
- In the source language nothing is asked and the condition is the same text as before.

## Which code?
- `pg_tr_search_shop()` (`includes/fn/translate.php`), its reader `pg_tr_search_shop_find()` (`includes/translate/search.php`), beside the site search's and with its words and fold ([[site-search-translated]]), so i, I, ı and İ are one letter.
- `pg_catalog_product_search_sql()` and `pg_catalog_search_term_sql()` (`includes/fn/widgets_catalog.php`) add the found ids to the listing's condition as `OR products.id IN (…)`. The product switched on, the group and its reach are asked outside it, so no closed product or group is found.
- It has no limit of 100 as `pg_tr_search_catalog()` has: a listing counts and pages all it finds. It reads 2,000 matches at a time and keeps ids alone.

## When is a translation not searched?
- When the page does not show it. With no translation engine ready, a save does not read an item's texts again, so the old translation stays in the store beside new words. `pg_tr_search_shop_stale()` compares the field with the translated source text where the product or group was changed after its texts were read, and an option's label always.
- Machine and reviewed translations are both shown and both searched.

## What does it cost?
- Sandbox, 6,000 products, two languages, 36,000 translations, MariaDB: the reader 0.05 to 0.12 s, 1 to 10 more queries; the German page 0.28 to 0.39 s (0.23 to 0.30 before). The source language: same queries, same time (2026-12-28).
- The query walks `translation_uses` by its id and joins `translations` by its unique key.

## Test?
- `tests/shop_search_translated_page_test.php`.
