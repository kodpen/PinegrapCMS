---
name: unit-price-cart-line
description: The price per kilo, litre, metre or piece on a cart and checkout line, and the designer's Unit price and Content bindings beside Price: where, one read, never twice
module: unit_price, widgets_cart, widgets_express_order, cart_held
---

## Where does a buyer read the unit price in the cart?
- Under the price of one on each line of the cart and the Express Order, designed and classic, and of the cart that waits for a sign-in, before "Tax included" (#19491, PR #22869): "$57.58 / l". Before, only the shop window had it.
- The designer's cart lists (cart, checkout, mini cart) write it in `__item_price` in brackets, "$19.00 ($57.58 / l)": that value is plain text.
- It follows the price the line is charged at: an offer's, a price list's, the market's currency. The struck price beside it has none, and neither do the line's amount and the totals.
- Nothing is stored on the order: order pages, mails and prints have no unit price.
- None for a gift card, a donation, a product without a content, and a product deleted while it lies in the cart.

## Which function does a line call?
- `pg_unit_price_cart_html($order_id, $product_id, $minor)`: the finished `<small class="pg-unit-price">` or `''`. `$minor` is the line's price in hundredths; it is rounded, never cut (19.99 x 100 is 1998.99… as a float).
- `pg_unit_price_products($ids, $order_id)`: with an order it reads the content of all its lines at once. A place that has the rows and no order passes the ids before its loop.
- `pg_unit_price_line_text($product_id, $minor)`: plain text, for a list value.

## What do the bindings answer?
- "Unit price (e.g. per kg)" is `__unit_price`, "Content (e.g. 250 g)" is `__content` ("Content: 250 g"). The palettes of the product list, the product page, the wishlist and the order form offer both; `pg_unit_price_tokens()` answers them.
- Plain text, escaped by the renderer like a name. Empty without a content, and in any other widget: the element is then hidden and leaves no box.
- On a set's card `__unit_price` speaks for the cheapest variant and `__content` is empty: each variant has its own.
- On the product page both follow the chosen variant (`unit_price`, `content` in the script's rows and in `get_product`).

## Why does the line not stand twice?
- The price values carry the line in their markup already. `pg_unit_price_once($design, $values)` takes it out of them when the design places `__unit_price` as text (`pg_unit_price_placed()`; an attribute alone does not count). Products under `related` keep theirs.
- The variant script does the same when its data has `unit_price_placed` (`pg_civ_variants.js`).
- A new widget that offers the binding calls both.

## What does it cost?
- One query a page, for any number of lines. Sandbox, 50 lines, before and after: designed cart 157 and 158, designed Express Order 231 and 232, classic cart 172 and 173, classic Express Order 218 and 219; the same step with 4 lines.

Tests: `tests/unit_price_cart_line_test.php`.

Related: docs/memory/commerce/unit-price-shop-window.md, docs/memory/commerce/product-content-unit-price.md, docs/memory/designer/canvas-sample-product.md
