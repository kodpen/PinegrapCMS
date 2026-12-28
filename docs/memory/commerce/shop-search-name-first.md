---
name: shop-search-name-first
description: The order of the shop's own search (Catalog widget, classic catalog page): the typed text in the name comes before the text elsewhere; which name is read, what wins over it
module: site_search_order
---

## In which order does the shop list what a search found?
- While a text is typed and the sort is the listing's default: 0. the product whose whole code (ID / SKU, MPN, GTIN) was typed, 1. the whole text in the name, 2. every word in the name, 3. the whole text elsewhere, 4. every word elsewhere. Inside a step the listing's own order holds (#19695, #19804).
- Symptom: "saat" (watch) listed headphones with "30 saat pil" in their text before the three watches.
- A sort the buyer picks wins; "Default order" in the sort box is no pick. There is no setting and no sort value for it.

## Which rule compares the name?
- `pg_search_title_rank()`, the rule of "by relevance" ([[search-results-order]]), through `pg_shop_search_step()` (`includes/fn/site_search_order.php`). There is no SQL twin of it.
- The name is the one on the card, `pg_shop_search_name()`: the Product Name, else the ID / SKU, in the page's language. The translation is read from the language's loaded map and never counted as a text of the page.

## Where is it asked?
- Catalog widget: one query reads id and name of every product found, in the listing's order; `pg_shop_search_ids()` orders them. The count and every page are cut from that one list, so no product is on two pages; only the page's products are read whole.
- The widget's group cards stay above the products and are ordered among themselves by their name.
- Classic catalog page, both layouts: `pg_shop_search_items()`. A variant set is read by its own name, its variants' names and their codes. On a translated page, what the translations found elsewhere stays before what the source text found elsewhere.

## Where is it not?
- `get_catalog_search_results()` keeps its order: the site search (Search Results widget, classic Search Results page) reads it too and has its own setting.
- On a translated page the Catalog widget also finds the words the page shows: [[shop-search-translated-page]].

## In which order does `GET /products?search=` answer?
- Without `sort`, best match first (#19932): the product a code names, the text in the ID / SKU or name, the text in another code, its words alone (`pg_product_search_rank_sql()`), then by id. With `sort` the walk is the one named.
- Its cursor starts with `m.` and holds rank and id (`api_list_by_match()`, `includes/api/list_order.php`); under another sort it is 400 `invalid_cursor`. An unmarked cursor, handed out before, goes on oldest first.

## What does it cost?
- Sandbox, 50,000 products all found, 12 a page, whole page over HTTP, before and after: one word 0.80 and 0.64 s, page 20 0.78 and 0.70 s, two words 2.35 and 1.17 s, on a translated page 1.35 and 1.41 s. Classic page (prints all): 7.7 and 7.8 s.

## Test?
- `tests/shop_search_name_first_test.php`.
