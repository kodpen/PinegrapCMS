---
name: product-reference-price-storefront
description: Reference price on the storefront: __reference_price / __reference_label tokens, variant payload, legacy catalog print, one page read by pg_price_reference_page()
---

## Which tokens carry it?
- `__reference_price` (the amount with the visitor's currency, `pg_visitor_money()`, escaped like `__original_price_formatted`) and `__reference_label` (through `lang()`): `catalog_listing` cards and `catalog_item_view` (`includes/fn/widgets_catalog.php`). Both `''` when there is nothing to show, so a bound element collapses; the not-found map and group cards print them empty.
- Built by `pg_price_reference_tokens()`. Labels (`pg_price_reference_label()`): `lowest` "Lowest price of the last {var:1} days", `current` "Current price", `manual` "Regular price".
- The variant payload (`$vproducts`) carries `reference_price` / `reference_label`, so `pg_civ_variants.js` swaps them with the rest.
- Designer: "Price" group of `SW_CATALOG_TOKEN_GROUPS` and `SW_CATALOG_ITEM_TOKEN_GROUPS`; `__reference_price` is a currency sample, `__reference_label` a text sample.
- The product page starters of the layout gallery (`_pg_st_product_price()`) place the line in a `pg-hide-if-empty` box; "Load Default Layout" does not.

## When does a product get one?
- `lowest_*`: only while the price shown is reduced by an offer (the rules ask for the price before an advertised discount); a regular price gets none.
- `manual`: the compare-at price when above the price shown, offer or not.

## How is a page read?
- `pg_price_reference_page($items, $now)`: `$items` is id => `price` shown (minor units, rounded) and `reduced`. At most two statements per page, never per product: `pg_price_history_page_since_sql()` (the oldest moment a current price began, among the reduced products) and one `pg_price_history_window_sql()` from that moment minus the rule's days to now. Rows are grouped by product; each product's end comes from `pg_price_history_reference_window_end()`, then `pg_price_history_reference()`. Under `manual` one `compare_at_price` read instead, behind `pg_compare_at_price_ready()`.
- Both readers skip rows of another currency than the base (price-history-hunt.md).
- `pg_price_history_reference_window_end($rows, $now, $current)`: the newest row at or before now starts the current price; when the row before it is higher, the window ends at that row's `changed_at`, else now (product-reference-price-decisions.md). A row stamped after now is ignored.
- When the price shown (`$current`, passed by `pg_price_reference_page()`) is not the newest row's, it began after that row and the window ends now: an offer made deeper, or a new offer right after another, reaches the history up to an hour late, and ending at the earlier reduction's start showed a lowest above that reduction's price (bug hunt PR #12710).
- The listing reads once for the page; the product page once for the variant group (or the product alone), its related cards once more.

## And the legacy catalog page?
- `get_catalog.php` calls `pg_price_reference_catalog_items($items, $discounted_product_prices)` once per item list (top/featured/new together, the list, the custom layout's items); product groups and donations get none.
- System layout: `pg_price_reference_html()` adds `<div class="reference_price">` (label and amount spans) after the product's `<div class="price">`; nothing else moves.
- Custom layout: `$item['reference_label']`, `reference_price` (plain text amount) and `reference_price_info` (the same HTML line). The starter `includes/templates/catalog.php` prints `reference_price_info`; layouts already saved print it only when edited.

## And the legacy Catalog Detail and Search Results pages?
- Both print the same line under a product's price (a group gets none); a custom detail layout gets `$reference_label`, `$reference_price`, `$reference_price_info`; its starter layout does not print them (price-history-hunt.md).

Related: product-reference-price.md, product-reference-price-cards-forms.md, docs/memory/designer/token-dictionary.md
