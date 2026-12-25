---
name: sold-out-product-page
description: A sold-out product's own page: when the item view draws Add to Cart disabled (no choice left that can be bought), and the stock note's fall-back to "Out of stock"
module: widgets_catalog
---

## When does a product's page draw Add to Cart disabled?
- When the product shown is out of stock by the rule of `__out_of_stock` (stock tracked, none left, no back order) and the page offers no other product that can be bought: `pg_civ_sold_out()` (`includes/fn/widgets_catalog.php`, pure).
- Decided at the draw of the catalog item view, so the shipped templates, the starter and a page a site designed itself all get it; no stored page is written. The button keeps its words and its place: `pg_civ_submits_disabled()` adds `disabled` to the submit buttons of the add-to-cart form.
- A button that submits another form (`form="…"`: "Notify me", the search, the currency) stays usable.

## What about a page with variants?
- While one variant can be bought the server draws the button as before, and `pg_civ_variants.js` switches it with the variant picked.
- When every variant is out the server draws it disabled; the script keeps it so, and enables it when its refresh finds the variant back in stock.
- A classic layout's product list (`product_choice`) counts as a choice in the same way.

## What does the stock note say without a message of the product's own?
- `__out_of_stock_message` falls back to the label "Out of stock" (`__out_of_stock_label`). A message the owner typed is shown as it is.
- A product with back order on and no message shows no note: it can be ordered.
- The variant script gives a sold-out variant the same words, on a pick and after its refresh.

## What if a post still arrives?
- `catalog_detail.php` refuses it as before (an old cached page, a hand-made post).

## Why?
- Architect (2026-12-23): the rule of the lists ([[list-add-to-cart-open-amount-donation]]: Add to Cart only for a product that goes into the cart with one press) holds on the product's own page. Before, the visitor learned it from an error after pressing.

## Tests?
- `tests/sold_out_product_page_test.php`; the script's part in `tests/civ_variants_text_test.php`.
