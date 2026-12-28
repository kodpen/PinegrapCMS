---
name: cross-sell-hunt
description: The cross-sell items bug hunt (2026-12-06, PR #13980): six faults fixed in the cards of products bought together and the public action, what read clean
module: widgets_catalog
---

## Which area did the hunt read?
- `get_cross_sell_items.php` (public action `get_cross_sell_items`), `_civ_get_cross_sell_items()` and `_civ_normalize_xsell_item()` in `includes/fn/widgets_catalog.php`, `pg_sw_list_product_related_rows()`, `pg_panel_get_cross_sell_for_product()`, `cross_sell.src.js`. Tests: `tests/cross_sell_items_test.php`.

## What did it fix?
- An offer's half minor unit is rounded on a card (`round()`), as the product page and the listing do; it was cut with `(int)`, one kurus lower.
- A product bought together that sits in a select (variant) group comes as its group: the card shows the group's lowest price (`price_range`), the sticker only for a single discounted product. It showed 0.00, and an offer on a product whose id matched the group's id.
- Without a detail page a card links to `#`; `get_cross_sell_items()` wrote `//address`, a link to another host. The card's link is built from the widget's detail page in both tiers.
- The ordered-together read has `LIMIT 100`: each row read costs a group tree walk and an item query.
- The fallback (products of the same groups, `_civ_xsell_sibling_sql()`) reads only groups switched on (a binned group is off) and not select groups: it offered the product's own variants and products of closed groups.
- A product on the visitor's cart lines (saved for later left out) is not offered on the product page (`_civ_xsell_cart_products()`, `_civ_xsell_drop_in_cart()`); a variant group's card stays. Visitors with a cart bypass the page cache.
- A gift an offer put in at no price is not "bought together" (#22675): the free sample of every order led the row of every product.

## What read clean?
- Disabled and binned products (`products.enabled`), the group tree walk (enabled groups only), the variant redraw (`_civ_cross_sell_part_html()`: enabled product, the widget's own kind), malformed requests, escaping in the list rows and in `cross_sell.src.js`.

## What was left?
- A market's fixed price is not on the cards, as on every printed catalog price (`commerce/market-prices.md`).
