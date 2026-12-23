---
name: card-to-be-charged
description: An order whose card no gateway charged reads "Card to be charged", waits like an unpaid bank transfer until Payment Received; how older orders are told apart
module: card_charge, ecommerce, order_list
---

## When does an order read "Card to be charged"?
- `pg_order_card_uncharged($order)` (`includes/fn/card_charge.php`; SQL twin `pg_order_card_uncharged_sql()`): method Credit/Debit Card, no `transaction_id`, `paid_at` 0, `total` above 0, `type` online, placed since the limit below.
- That is a store taking cards with no payment gateway: the card is kept for staff to run by hand (`card-data-manual-processing.md`). Before, such an order read Paid and stood under To ship, though nobody had charged it (#18980).
- `pg_order_payment_not_arrived()` asks it, so the order is under Awaiting payment and out of To ship like an unpaid transfer; sales figures count it as they count one. A review of its products is not a verified purchase until it is paid. The buyer reads "Your card has not been charged yet …" on the receipt and the account's order page (a site's own modified layout prints it only if it has `$payment_confirming_note`).
- A row must carry `transaction_id`, `order_date`, `paid_at` (and `type`): one that lacks them cannot tell and is not judged.

## How does the wait end?
- Payment Received on the order screen or a form record (`pg_order_mark_paid()`), or a receipt that closes the order's ERP invoice. The Orders list and the API have no such action, as for a transfer.
- Take Back Payment Received and an invoice that stops being paid put it back (`erp-order-waits-again.md`), only where `paid_at` is after `order_date`: a gateway's charge writes the order date.
- A cancellation owes no refund for it; the cancel window says why in one line.

## What of the orders placed before?
- `paid_at` was never written for a card run by hand, so on an older order 0 means not known. Such orders read as before and stay where they were.
- The limit is the `config_text` row `card_charge_since`, a moment compared with `orders.order_date` (`pg_card_charge_judged()`). The first order the checkout places on an uncharged card writes it once (`pg_card_charge_open()`, `pg_config_text_claim()`), before the order completes; it never moves. No row: no order is judged.
- The value is that order's own date less 60 seconds, so of two checkouts completing at the same moment neither falls before it.
- Not an order id: an id is given when the cart is opened, so a cart opened earlier and placed later would read Paid for ever.
- `order_date` is written when an order is placed and stays through a restore or an edit. The one path that dates an order back is a base currency move (`base_move_in_flight.php`), to the moment of the move.

## What if a gateway charged but named no transaction?
- The checkout writes the order date as `paid_at` then too (`pg_order_card_was_charged()`: a driver's `paid`, or a legacy gateway not set to Authorize). A pending or only authorized payment without an id is not made paid by it.

## What is never "Card to be charged"?
- A pending Stripe or PayPal payment, an order with nothing to pay, cash on delivery, an order on the ERP account, a marketplace order, a counter sale.
- "Cancel unpaid bank transfer orders after N days" reads Offline Payment only: it expects no transfer, and the delay is the store's.

Tests: `tests/card_to_be_charged_test.php`, `tests/order_unmark_paid_test.php`.

Related: docs/memory/commerce/order-nothing-to-pay-hunt.md, docs/memory/ui/dashboard-ops-ship-paid-only.md, docs/memory/api/api-order-payment-state.md
