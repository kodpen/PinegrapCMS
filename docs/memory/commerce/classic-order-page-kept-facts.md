---
name: classic-order-page-kept-facts
description: What the classic receipt and My Account order pages say of a placed order later: its struck-through price, cancelled and refunded, no thanks for a cart, a receipt page with no order
module: order_page_facts
---

## Which price stands in the Price column?
- `order_items.price`, the price the line was sold at, in the order's own currency (`pg_order_line_price_output()`, `order-currency-screens.md`).
- Beside a line an offer lowered, the struck-through price is `pg_order_line_original()`. The order stores no price before the offer, so for a placed order it is the product's price recorded in the price history at the order's date, offer rows left out (`product-price-history.md`).
- Nothing is struck through when the history has no row that old, the row is in another currency than the base, or it is not above the line's price. `products.price` of today is never used for a placed order.
- An open cart (`incomplete`) keeps today's `products.price`: its offer is worked out on it.
- In a currency without decimals it is the whole price the shop asked: `struck-price-whole-units.md`.
- Symptom (#18430): a product made dearer after the sale showed the new price struck through on every old receipt.

## What does My Account's order page say of a cancelled or refunded order?
- `pg_order_page_state_html()` draws a notice above both layouts, so a custom layout saved long ago carries it too: "This order was cancelled.", the cancellation reason, the refund words of the designed page (`pg_sw_entity_refund_words()`), and Total Refunded, what return invoices credited and Net Total as the shop's order screen has them (`customer-value-return-invoices.md`).
- An order with neither draws nothing; a cart never does.
- Symptom (#18432): the page looked as on the day of the order.

## When are the products' order receipt messages printed there?
- Only for a placed order that is not cancelled (`pg_order_page_messages_shown()`). A cart has bought nothing yet ("Thank you for purchasing", "Download now", #18622); for a cancelled order the notice says it once.

## What does the receipt page say when this browser has no order?
- "A receipt is shown on this page only right after an order. Its copy is sent by e-mail.", with the link into the shop, or to the site when there is no shop page or the shop is off (`pg_order_receipt_none_html()`). Answer 404 as before.
- It never says whether an order exists: the page only knows that this session has none (#18454).

## Why has the receipt e-mail no Frequency column?
- Six columns made "Recurring Charges" 430 px wide on a 390 px phone (#18505). In the e-mail the frequency stands under the description (`pg_order_receipt_frequency_line()`), in the system layout and in `includes/templates/order_receipt.php`, which is told by `$email`. The page keeps six: its stylesheet stacks them.
- A custom layout copied from the template before keeps its own six columns.

Test: `tests/order_page_facts_test.php`.

Related: docs/memory/commerce/order-page-stored-figures.md, docs/memory/commerce/order-currency-screens.md, docs/memory/commerce/mail-link-thing-gone.md
