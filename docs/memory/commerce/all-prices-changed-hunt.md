---
name: all-prices-changed-hunt
description: Bug hunt of a shop that changes all its prices in one afternoon (2026-12-23): open carts, audit lines of the quick edit and the import, the bulk result's wording; what read clean, what was left
module: cart_product_changes, market_prices
---

## What was fixed?
- An open cart whose product's price changed says so on the next cart or checkout page, up or down (`cart-product-changes-hunt.md`).
- A cell changed in place in the products list, and every product an import updates or creates, writes an audit line. Before, a wrong price set there had no "before" to go back to.
- The Catalog Manager's bulk price change names the way and the amount and counts the products whose fixed market price it left (`product-bulk-price-edit.md`).

## How is a wrong bulk percentage taken back?
- There is no undo. The Site Log has the amount ("price raised by 12.5%"), and the audit trail each product's price before.

## What read clean?
- Product page and its JSON-LD, category list, "from" range of a group, site search and the price filter read `products.price` live. The page cache is marked by every signed-in or API write.
- Price history, marketplace queue and summed sets follow the product screen, quick edits, both bulk edits, the import and the API.
- A cart opened again by its link says what changed since it was left. A product page left open adds the product at today's price, which the cart shows at once.
- Quantity prices are worked out from the list price; an offer larger than the new price stops at 0. A compare-at price that is no longer above the price is not shown.
- A bulk change of 1,500 products finished under a 2 second limit.

## What stays as it was on purpose?
- Fixed market prices, an ERP account's own prices and a listing's own marketplace price are typed figures: no price change moves them.
- Product feeds follow at their daily build (`product-feed-serving.md`).

## What was left?
- Products › Modify Selected still says only "price changed": issue #18639.
- A summed set whose price follows its products writes no audit line: issue #18640.
- "Recently added" in the catalogue sorts by the last edit, so a price change reorders it: issue #18641.
- The cart total in the page header is one request behind after a price change: issue #18642.
