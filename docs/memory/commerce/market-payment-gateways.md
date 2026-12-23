---
name: market-payment-gateways
description: How PayPal Checkout, PayTR and iyzico charge and refund a market's order in its own currency (MK8): the order settings, the webhook amount, iyzico's protected currency left out of such an order
module: payments
---

## In which currency do they charge an order?
- In the one its amounts are kept in (`pg_order_amount_currency()`), as Stripe does (`market-payment-methods.md`). Each driver has a pure `pg_payment_<key>_order_settings($settings, $order)` that sets `currency`; nothing is converted, the order's minor units are sent as they are.
- PayPal: called first in authorize, complete, the capture's answer, refund and cancel. The capture is checked against the order's currency; a lira order is still refused ("PayPal does not take payments in this currency."), a euro market of a lira store is not.
- PayTR: called in authorize (the get-token `currency`, TRY as `TL`). A refund names no currency: PayTR gives it back in the payment's own.
- iyzico card and Pay With Iyzico: called in authorize and complete (the 3-D Secure return, the PWI return).

## What does the PayPal webhook report now?
- `notify()` gives the capture's amount in whatever currency PayPal names, with the currency in `raw.currency`; the callback completes an order only when that is the order's own currency (`payment-callback.md`). Before, an amount in another currency than the base was dropped.

## What about a fraction of a yen?
- A part refund with a fraction of a whole-unit currency (JPY) is refused by Stripe and PayPal Checkout: "JPY has no decimals: refund a whole amount, or everything that is left of the payment.".
- The whole rest (`pg_payment_refund_is_rest()`: total less refunded_amount) goes back with no amount, as the service counts what is left.
- Before (fixed in the payment-drivers bug hunt), Stripe rounded the part (123.50 JPY gave back 124, the order recorded 123.50) and PayPal said "The refund amount must be greater than 0.".
- A zero-decimal market's order total is whole: the cart rounds every amount to whole units (`market-currency-whole-units.md`, #13470). The drivers stay strict: PayPal refuses a fraction and a message's amount must equal the total, so a missed path shows itself instead of passing as paid.
- Before (#13270), a converted shipping rate, a price under the rule "none", a tax or a percentage left hundredths: PayPal refused the order ("The payment was not accepted."), Stripe charged the rounded total and its `payment_intent.succeeded` did not match the order.

## What happens to iyzico's protected currency?
- For a market's order (charged_currency not the base) `pg_payment_iyzico_order_settings()` clears `protected_currency` and `protected_rate`: the order is charged in its own currency unconverted.
- The installment table under the card (`pg_payment_iyzico_installment_table()`) prints the cart's amount with the symbol of the cart's display (`pg_order_display()`), the base symbol when none is set. Before (fixed in the payment-drivers bug hunt), a euro market's cart showed its euro figures with the lira symbol.
- A base order keeps today's behaviour: converted at today's rate into the protected currency.
- A card refund asks iyzico the payment's currency first, so the one of a converted order is refused (`payment-iyzico-refund-currency.md`).
- A store that wants the protected currency's refunds gives that currency's buyers a market.

## Tests?
- `tests/payment_gateways_order_currency_test.php`.
