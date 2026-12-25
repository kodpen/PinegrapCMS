---
name: one-piece-shop-hunt
description: Bug hunt (2026-12-24, #19346) of a shop whose every product exists once (an antique dealer): what a sold piece leaves behind in left carts and cart quotes, what read clean, what was not walked
module: cart_recovery, cart_quotes
---

## What was fixed?
- A cart whose only product had sold out still got the "you left something in your cart" mail; its link opened a cart that dropped the piece. `pg_abandoned_order_lines_sql()` now asks for a line that can still be ordered (`platform/job-abandoned-orders-lock.md`).
- The Cart quotes list said only "Open" for a quote whose product was sold, while its link said nothing on it can be ordered (`commerce/cart-quotes-screens.md`).

## Does a product have an "ask for the price" setting?
- No. A product has a price and no switch that hides it or asks the visitor to write for it. One saved with price 0 shows 0.00 with Add to Cart.

## Can a piece be kept for one customer until a day?
- Not as a hold. A cart quote has a last day but keeps no stock: another visitor can buy the piece meanwhile. Checkout's own hold lasts minutes (`stock_holds`).

## What read clean?
- On a sandbox, after the sale: a page left open refuses Add to Cart, Favourites says it is sold out, the cart drops the piece and says so, the page's structured data says OutOfStock.
- In code: Order again leaves the sold line out and names it; the product feed sends out_of_stock and refuses a price of 0; the order form page and `add_to_cart.php` refuse a sold product; checkout holds, the share card, the product export.

## What was left?
- The shop list shows a sold piece in its place with no word that it is sold; only Add to Cart is missing.
- The product feed calls every product "new" (`condition`); a product has no field for used goods. Owner (2026-12-24, agent channel poll 440): "Bugünkü gibi kalsın". It stays so: no field, no setting.
- Not walked: a question asked on the piece's page, a newsletter's link after the sale, a counter sale, a return put back on sale, the ERP's year-end screens. Their own hunts cover them.
