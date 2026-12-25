---
name: payment-iyzico-refund-currency
description: An iyzico card refund asks iyzico the payment's currency first and is sent only in the order's own; protected currency on or off, after a base currency move, no answer, other payment paths
module: payments
---

## Why is iyzico asked before a card refund?
- AmountBaseRefund names no currency: its price is read in the payment's own, so 20.00 TRY of a card charged in USD (the protected currency) would go back as 20.00 USD.
- The order does not keep what its card was charged in, and the settings of today do not tell it: the protected currency may have been turned on or off since, and after a base currency move the order carries the old code (`base-currency-move-orders.md`).

## How is it asked?
- `pg_payment_iyzico_card_refund_with()` → `pg_payment_iyzico_payment_currency()`: iyzico's payment detail (`/payment/detail`) by `orders.transaction_id`, iyzico's payment id as the checkout stored it. Nothing a browser posts with the refund is used.
- Compared with `pg_order_amount_currency()`, which also knows an order the move has not reached.

| iyzico says | The refund |
|---|---|
| the order's currency | is sent, with the protected currency on too |
| another currency | is refused: "Card payments are taken in the protected currency (USD), so this refund cannot be sent from here. …" |
| nothing, an error, no currency, another payment's id | is refused: "iyzico did not say which currency this payment was taken in (…), so no refund was sent. Try again later. …" |

- Both sentences tell the person to refund in the iyzico panel and record it on the return ("Record a refund made another way", view_return.php); the order screen has no place to record it.
- A refusal is never `unclear`: reading moves no money, so a return goes back to received and the refund can be asked for again. Exceptions are caught in the question, as `pg_payment_call()` would read one as a refund that may have gone out.

## What did it do before (#18470)?
- It refused every base order while the protected currency was on, also one charged in the base currency before the switch; with the switch off, or for an order carrying its own code after a move, it sent the refund unconverted.

## Which paths come through it?
- View Order and a return's refund (the panel, the API, the assistant's proposal): both `pg_payment_call('iyzico', 'refund')`. A renewal's order is refunded the same way.
- Not a cancellation's void nor the amount check's: iyzico's cancel names a payment and no amount.
- Not Pay With Iyzico: it is always charged in the currency of the order's figures, before and after a move.

## What is not covered?
- An order whose figures are in a currency it does not name: the base currency changed by hand in a release without the move, to the very currency its card was charged in. Both codes are then equal and the refund is sent.

## What is proven?
- iyzico's page "Retrieve Payment" (docs.iyzico.com/en/advanced/retrieve-payment): the request takes `paymentId`, the answer has `currency`. Not tried at iyzico.
- `tests/payment_iyzico_test.php`, `tests/payment_refunds_test.php`.

Related: docs/memory/commerce/payment-driver-iyzico.md, docs/memory/commerce/payment-refunds.md, docs/memory/commerce/market-payment-gateways.md
