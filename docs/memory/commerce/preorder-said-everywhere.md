---
name: preorder-said-everywhere
description: Where sold out and a running pre-order are said besides the shop widgets: the shipped cards' stock note, the page's Product block and feed, Edit Product's head, the dashboard's To ship
module: preorder, seo, product_insights, widgets_starters, order_list
---

## What does a shipped product card say of the stock?
- Under its price the stock note `pg_sw_stock_note()` (`includes/fn/widgets_starters.php`): a badge "Out of stock" (`__out_of_stock_label`) or "Pre-order, ships from <date>" (`__preorder_label`; "available from" for what is not shipped, [[preorder-not-shipped]]). Both are empty for any other product, a back order too, and the note is left out (#19372). Before, a sold-out card only lost its Add to Cart.
- Every price of a `catalog_listing` in the design templates carries it, the gallery's three starters and the editor's default catalog list (`_buildStarterTree()`, the shop page of most templates). A new card calls the function; `tests/shop_card_stock_note_test.php` counts one note a price.
- Its size is its own (`fs-6`, the text `small`): in a card whose price is `fs-5` it ran to five lines on a phone.
- A site made before keeps its own card: its designer binds "Out of stock label" and "Pre-order note" under the price.
- Add to Cart: gone for a sold-out product; kept for a pre-order and a back order.

## What does the page's Product block say of a pre-order?
- `PreOrder` with `availabilityStarts` (`pg_product_jsonld_stock()`, `includes/fn/seo.php`), read by the Catalog Detail page and the product page widget, a variant group's page included (#19373). Before: `BackOrder`, or `InStock` for an untracked product.
- The day is the shopping feed's: `pg_preorder_active_date()` and `pg_preorder_moment()`. A day that has come and stock in hand end it on the page and in the feed alike. The catalog page's own feed, designed or classic, says `preorder` with `g:availability_date` too (`_pg_product_rss_stock_xml()`; the classic one said "in stock" before #24111).
- A pre-order whose limit is reached is `OutOfStock` on the page and in the feeds.
- A back order without a day stays `BackOrder` on the page and `in_stock` in the Google feed, as before.
- Google: `PreOrder` is a merchant listing availability; `availability_date` maps to `Offer.availabilityStarts`, a DateTime (Merchant Center help 6324470). Not run through Google's checker.

## What does Edit Product's head say?
- "Pre-order" (blue) while one runs, tracked or not, before "Backorder" (#19375, `pg_product_insights_stock_pill()`).

## What does the dashboard say of an advance order?
- An address with only running pre-orders is not to ship: `pg_order_list_quick_sql('to_ship')` leaves it out by the pick waves' condition (`pg_preorder_address_waits_sql()`), so the lane, Next up, the greeting, the pipeline flag, the menu count, the digest and the list the count opens agree (#19374). One line that ships now, or another address, keeps the order in, and only the addresses to send are its packages.
- Late counts from the day the first address could be sent, not from the order's date (`pg_preorder_order_waiting_since_sql()`).
- All Orders without a filter and the advanced filter "Shipping Status: Unshipped" still list it. An order placed more than 30 days before its day stands in the lane's quiet line of older orders once the product is out.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/sold-out-product-page.md, docs/memory/commerce/book-launch-hunt.md
