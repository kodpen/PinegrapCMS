---
name: list-add-to-cart-open-amount-donation
description: Which products a list (catalog card, Favourites row) offers Add to Cart for: not out of stock, not an open-amount donation, not only an event's ticket; catalog_detail.php writes no donation line of 0 (#15076, PR #15087)
module: widgets_catalog
---

## Which products get Add to Cart from a list?
- Only one that goes into the cart with one press. A catalog card (`catalog_listing`) and a Favourites row (`wishlist` widget) drop the button for a product out of stock (tracked, none left, no backorder), for an open-amount donation, and for a product that is only an event's ticket ([[event-ticket-only-by-date]]).
- Open-amount donation: `products.selection_type = 'donation'` with price 0, `pg_catalog_product_open_amount($row)` (`includes/fn/widgets_catalog.php`). A donation with a price is added as today.
- The card's own link still leads to the product page, where the amount is typed. Templates are not touched; only the button is left out.

## Where is the rule applied?
- Catalog card: the strip of `data-pg-catalog-atc` buttons in `_render_system_widget_catalog_listing()` runs for `$out_of_stock || pg_catalog_product_open_amount($p) || isset($_pg_ticket_only[$pid])`; the listing query reads `products.selection_type`.
- Favourites: `pg_wishlist_widget_can_add()` = `pg_wishlist_widget_in_stock()`, not open amount and not `ticket_only`; it decides `wishlist_add_to_cart`. The stock flags (`item_in_stock`, `item_out_of_stock`) and the Out of stock label use `pg_wishlist_widget_in_stock()` alone, so a donation is not shown as out of stock.

## What if a post still arrives?
- `catalog_detail.php` computes a donation's amount as market price × quantity; when that comes out 0 (an old cached page, a hand-made post) it writes no line and redirects to the product page (`pg_sw_catalog_detail_page_name(0)` + `address_name`), else back to `current_url`. No error message is set.
- The product page's own amount field and the order form (`order_form.php`) are unchanged.

## Why?
- Architect (2026-12-11): an open-amount donation cannot be added from a list, the same rule as out of stock. Before #15076 Add to Cart on "Recurring Donation" put a line of quantity 1 and amount 0 in the cart.

## Tests?
- `tests/catalog_open_amount_donation_test.php`, `tests/wishlist_widget_test.php` `test_wishlist_widget_can_add_open_amount_donation()`.
