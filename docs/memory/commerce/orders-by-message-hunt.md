---
name: orders-by-message-hunt
description: Bug hunt of orders by message (2026-12-28): a cart quote opened in two browsers, emptied, cut to stock, its order cancelled, its link copied on a phone; read clean, left
module: cart_quotes
---

## Which road does an order by message take today?
- No placed order has a payment link (`phone-order-hunt.md`). The link a seller sends is a cart quote's: the customer opens it without an account, the products go into their cart and they pay at the site's checkout.
- A price agreed by hand, a line that is not a product and a delivery fee exist only on an ERP sales quote, which takes no payment.

## Why did a quote stay Open after its order, and its link double the cart? (#22993)
- The link was opened in two browsers (the message app's own, then the phone's). `cart_quotes.order_id` names only the last cart filled: the first browser's order left the quote Open, and a second press there put every product in again.
- The visit keeps the quotes that filled each cart: `$_SESSION['ecommerce']['cart_quotes'][order id]` (`pg_cart_quote_visit_keep()`, `pg_cart_quote_visit_ids()`). `pg_cart_quote_filled_cart()` asks both; `pg_cart_quote_order_completed()` settles both.
- A payment message completes an order with no visit: `init.php` calls `pg_cart_quote_visit_ordered()` where the ordered cart leaves the buyer's visit, at their next request.

## When is a quote ordered? (#22993)
- When the order holds at least one of its products, not one added by an offer (`pg_cart_quote_bought()`). Before, a customer who emptied the cart and bought something else closed the quote. Now it stays open and its `order_id` returns to 0.

## What do the link and the list say when things changed? (#22993)
- Fewer pieces than asked (stock, maximum): `pg_cart_quote_plan()` returns `cut` (product id => asked); the link page says "Only 3 of 5 pieces can be ordered now." under the product, the list under the Open badge. Before, 5 became 3 without a word.
- The order was cancelled: the link page says so and asks for a new link; the list says "The order was cancelled." and keeps Open the order. A deleted order: "The order was deleted." with no link. The quote is not reopened.
- The one-time link has a copy button (`pg_cart_quote_link_html()`), in the notice of a new quote and of New link: at 390 px the box shows about a third of the address.

## What read clean on the sandbox (2026-12-28)?
- The link page, cart and checkout as a guest at 390 px; a new contact with only a name and a number, found by number in the quote form; two quotes of one product capped to the stock when the cart is drawn.
- Read, not tried: a cart whose payment has started is kept from changes by `pg_order_under_payment_visit()`.

## What is left?
- Two browsers can both order from one quote: the second cart was filled while it was open. A quote holds no stock.
- A guest's order is not tied to the contact the quote names.

Test: `tests/cart_quotes_test.php`.
