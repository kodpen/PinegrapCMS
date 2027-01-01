---
name: order-under-payment
description: An order whose payment has started keeps its customer and billing details until the payment service says what became of it; which answer of each service counts as what
module: order_under_payment, payment_earlier, cart_link_owner
---

## Whose is an order while it is being paid?
- An order whose payment has started keeps its customer and its billing details. Architect (2026-12-25), on the owner's rule "whoever completes it" (`cart-link-order-owner.md`): whoever started the payment is the one completing.
- Taken: the order is completed for its own customer. Refused, cancelled or run out: the cart opens as any other. Still open, waiting for the buyer's money, or no answer: nothing on the order changes and the page says that this cart is being paid for and can be opened later.

## Who asks, and what?
- `pg_order_under_payment($order_id)` (`includes/fn/order_under_payment.php`) answers `free` (the payment lock is held for the caller's write, `pg_payment_order_unlock()` after it), `open` or `taken`. Every place that writes the customer or the billing details of an unfinished order asks it first; a new one must too, or leave an order whose payment has started alone (`pg_carts_take_details()`).
- A visit that opens a cart asks `pg_order_under_payment_door()`; `own` is the visit that started the payment: it gets its cart back and nothing is written. A sign-in asks `pg_order_under_payment_may_bind()`; refused, the account is put on the cart once the payment is settled. `init.php` asks for a form sent by a visit whose cart somebody else is paying.
- That question in `init.php` stands after the visitor's currency and market are defined (#24336): a payment found taken completes the order there, and its receipt prints prices. Before, the request died in the middle: the order read complete without its points, receipt, stock, rights and mails.
- A page being drawn writes through `pg_order_under_payment_bill()`: the designed express order's tax address and the VAT id asked about again on the order preview. The Workspace refuses a change of the PO number or the custom fields of such an order.
- Whoever opens a cart whose payment ran out makes the order let go of that payment: `payment-current-reference.md`.
- An order without a started payment asks nobody. An answer is kept for 60 seconds (`data/cache/order_payment`), so a link opened often sends one question a minute.

## Why a question of its own for each driver?
- `earlier()` can end a payment or give money back; `pg_payment_<key>_look()` only reads. A payment over by the clock is then ended through `earlier()`, as the checkout does (`raw.withdraw`).
- The clock is `pg_payment_look_seconds()` (35 minutes, as iyzico's in the checkout). It never ends a payment that waits for the buyer's money.

| Driver | Waiting | Ended by the clock | None |
|---|---|---|---|
| Stripe | `processing`; voucher, bank transfer, unknown step; other total or part returned | `requires_action` at the bank's page, app or QR | `requires_payment_method`, `canceled`, returned, 404 |
| PayPal | capture `PENDING`; other total | not `COMPLETED` | `VOIDED`, `DECLINED`, `FAILED`, `REFUNDED`, 404 |
| iyzico, Pay with iyzico | taken for another total | its page or bank step open | `FAILURE`, closed |
| PayTR | other total or part returned | inquiry says 004 (not found) | wholly returned |

- No answer, no keys or an answer nobody can read: `open`. So is an order marked as sent to a gateway that cannot be asked (`payment-unanswered-mark.md`).

Test: `tests/order_under_payment_test.php`. Related: commerce/cart-link-order-owner.md, commerce/payment-asked-before-close.md, commerce/order-completion-from-payment.md
