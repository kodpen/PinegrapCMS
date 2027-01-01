---
name: order-refund-cancels
description: When a refund on View Order cancels its order: an amount of all the money always, chosen lines not while gift cards or store credit still pay for goods left on it; the one function (#24071)
module: order_refund_stock
---

## When does a refund cancel the order?
- Never before all of the payment money is back: `refunded_amount`, with what the order's ERP card paid back (`order-refund-after-erp-paid-back.md`), reaches `orders.total`, which holds no gift card or store credit money. An order of 0 stays.
- An amount that names no line then always cancels, and the lines the cards paid for go too. The window says so before the press.
- Chosen lines cancel, unless goods stay on the order while a gift card or store credit paid a part that is not back, or the ERP card paid some back: then only the lines go (stock, points, folder access, the refund's own e-mail) and the rest stands.
- Architect (2026-12-31, agent channel message 14218): this rule. Reason: the lines say what goes back. Before, one line of $40.00 on an order of $120.00, cards $80.00, cancelled all three lines and wrote to the buyer that the order was cancelled.
- The published 2026.4.10 cancels on the payment money alone.

## What are "goods that stay"?
- Units of a charged, priced line that no refund by lines and no refunded return gave back (`pg_order_refund_units_kept()`). One unit of two is goods.
- Shipping, tax and a surcharge are none: left behind, they do not hold the order. Nor is a free line, which no card pays for.
- An invoice whose lines do not match the order's: the open lines of the invoice alone decide.

## Who decides, and who reads it?
- `pg_order_refund_cancels($plan, $noted)` in `includes/fn/order_refund_stock.php`. `pg_order_refund_plan()` keeps the answer as `cancels`; `pg_order_refund_book()` asks again with what the service really gave, and `pg_order_refund_follow()` follows that.
- Readers of `cancels`: the window's preview (`erp_refund_preview`), a dry run's `cancels_order`, an assistant's card (`whole` of `ws_order_refund_facts()`), "Put back into stock". Nobody compares the sums again.
- A refund that came back and is sent again reads from its `order_refunds` note whether it named lines.
- The till of a counter sale and the ERP's window: the same rule.

## What is said?
- No line chosen: what the cards paid, and that the whole amount cancels their lines too (`pg_order_refund_cards_text()`). Lines chosen: whether the order stays or is cancelled (`pg_order_refund_end_texts()`); a lowered amount takes the sentence away.
- An assistant's card says "The full amount goes back" only where no card paid a part.
- View Order afterwards: "Partially refunded", Net Total 0, no Refund button, and under the totals why the order stands and how it is ended (`pg_order_refund_stands_text()`).

## How is the rest ended?
- Known limit: no road of its own. A return record gives the cards' part as store credit or by hand; a cancel leaves it owed (`order-cancel-card-parts.md`). Either gives it once (confirmed 1, 2027-01-01).
- A counter sale keeps its Refund button: the last goods come off with 0, which cancels it.

Tests: `tests/order_refund_lines_test.php`, `tests/order_refund_stock_test.php`, `tests/order_refund_attempts_test.php`.

Related: docs/memory/commerce/order-refund-lines-without-erp.md, docs/memory/commerce/order-refunded-with-card-part.md, docs/memory/commerce/gift-card-part-owed.md
