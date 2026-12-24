---
name: payment-provider-of-order
description: Which provider took an order's payment (orders.payment_driver, "Payment Provider" on View Order): what refund, cancel and a return ask, older orders, a provider without keys, no answer at a return
module: payment_provider, payments
---

## Which provider does a refund or a cancel ask?
- The one that took the payment: `orders.payment_driver`, the driver's key (`includes/fn/payment_provider.php`). Before, a card order was credited to the Payment Gateway of now, so a shop that changed it could not refund the old orders.
- `pg_payment_provider_decide()`: the column; else a method of one driver (PayPal Checkout, PayTR); else a card payment id `pi_` / `ch_` is Stripe's; else the gateway of now, as before the column. The last one is a guess: it is asked, but never named.
- Decision: the schema decisions, part 98 (#19643). Empty for the frozen gateways, PayPal Express, bank transfers and older orders.
- Never told from an id of digits only: it may be a frozen gateway's.

## When is the column missing?
- Every read and write asks `pg_payment_provider_ready()` / `pg_payment_provider_select()` / `pg_payment_provider_values()`: without it everything is as before, but for the ids only Stripe gives.

## Who writes it?
- `submit_order.php` (sent away and completed; '' when no driver took the payment, whatever an earlier attempt wrote), `pg_order_complete_from_payment()` (its `$driver`: the callback, a form's fee, a booking's deposit), a renewal order (`subscriptions.driver`). No other place charges a card through a driver.

## What when the provider's keys were taken away?
- `pg_payment_provider_without_keys()` names it. Refund on View Order opens a window that says who took the payment, that it is refunded on that provider's own screen and where that is recorded, with a link to Connections for a manager. The cancel window, the notice after it, the Refund Pending banner and View Return name the provider. No other provider is asked.

## Where is the provider named?
- View Order (card orders), its panel link (`pg_payment_provider_panel()`: iyzico and Stripe at the payment), the REFUND ACTION REQUIRED line, `payment.provider` in the API (`api/api-order-payment-state.md`).
- Order Reports: the level and the filter "Payment Provider" show once `order_reports.summarize_by_1..3` and `order_report_filters.field` can keep `payment_driver` (`pg_report_column_keeps()`); an ENUM without it saves ''. A level the screen does not know is refused on save.
- The orders export: `payment_provider`, the last column (`orders-export-portions.md`).
- `pg_payment_provider_name($order)` gives its text; `pg_payment_provider_sql()` is the same rule in SQL.

## Where does a return go after the shop changed its gateway?
- To the driver its mode names, when this visit started that driver's payment for this order (`pg_payment_checkout_driver()` with `pg_payment_return_started()`); also when the method was switched off meanwhile. Order, amount and payment are still checked in `complete()`. The recurring lines follow that gateway too.

## What when the service cannot be asked at the return?
- No answer, 5xx, a refused key, no key: `unclear`, "No answer came from the payment service …, do not pay again", one alert a day for the order (`payment-unclear-alert.md`), and the state is kept. The same return later completes the order once. A 404 for the payment is a plain refusal.
- iyzico's bank return gives its `iyzipay_3ds_state` row back and keeps `unanswered` in the state: the next one reads the payment first and takes it only while iyzico says INIT_THREEDS / CALLBACK_THREEDS.
- The documents ticked before the payment wait in the session (`pg_payment_documents_kept()`): the checkout page drawn meanwhile asks for them again.

## Tested?
- `tests/payment_provider_test.php`, `tests/payment_unanswered_test.php`; a sandbox with stand-ins for Stripe, iyzico and PayPal, with and without the column. No real service.

Paid again after a change: commerce/payment-iyzico-earlier-payment.md
Related: commerce/payment-refunds.md, commerce/payment-provider-changed-hunt.md, commerce/payment-return-belongs-to-order.md
