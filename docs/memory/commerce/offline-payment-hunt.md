---
name: offline-payment-hunt
description: Bug hunt of cash on delivery, bank transfer and orders on account (2026-12-22, PR #17593): what the unpaid transfer sweep leaves out, credit limit, collection and payment name fixes, what read clean
module: ecommerce, cash_on_delivery, payments
---

## Which orders does the unpaid transfer sweep leave out?
- `pg_offline_payment_cancel_sql()` (`job.php`): paid, invoiced, on the ERP account, cash on delivery, shipped with a number. Since this hunt also:
- restored within the days: an order counts its days from the last `restore` row of `audit_log` (every Restore path writes one). Before, the next run cancelled a restored order again and mailed the customer.
- a booking's deposit ("Pay on arrival") while its booking is not `cancelled` or `no_show`. Before, the deposit order was cancelled for a transfer nobody was to make.
- nothing to pay (`orders.total` 0), whatever method was chosen before the total became 0 (`order-nothing-to-pay-hunt.md`).
- marked shipped without a tracking number (`order_items.shipped_quantity` > 0). Before, it was cancelled and its stock put back.
- an order a ticket of which was used at the door, a series ticket's entry too (#23043). Before, the bed a guest had slept in without "Payment Received" pressed was cancelled days later: ticket void, place free, the guest told so by e-mail. A guest who did not come has no entry: that order is cancelled as before.
- paid, shipped or invoiced while the batch of 50 runs: each order is asked again before its cancellation.

## What else was fixed?
- "Put it on my account" weighed a market order's total as base money (100.00 EUR as 100.00 TRY), and so the orders pending on the account.
- A cash on delivery label collected the whole total after a part was received on the order's ERP invoice.
- The classic receipt, its plain-text mail and View Order named an offline payment by the last checkout's session label: a transfer order read "Put it on my account", an order on the account "Offline Payment" on the next visit. Now `pg_order_payment_name_of()`.

## What read clean?
- The SMS code: wrong, for another phone number, after a submit sent back because the total changed (kept, then accepted), "Update Order" with the field empty.
- Payment Received: once only, gone after the press; an ERP receipt marks the order through the same function; a second one changes nothing.
- Reports count complete orders, unpaid ones included, by design (`erp/erp-awaiting-transfer-orders.md`). No reminder mail, no card payment of a placed transfer order and no API route that marks an order paid exist.

## What was left?
- A cancelled ERP receipt reopens the invoice but leaves the order marked paid; nothing takes `paid_at` back (issue #17597).
- (Closed) Pick waves and Pack take an unpaid cash on delivery order (#17598) and one on the ERP account: `cash-on-delivery-pick-pack.md`, `on-account-order-ships.md`.

Tests: `tests/offline_payment_sweep_orders_test.php`, `tests/on_account_market_order_test.php`, `tests/order_payment_name_test.php`, `tests/sms_codes_test.php`.

Related: docs/memory/commerce/cash-on-delivery.md, docs/memory/erp/erp-awaiting-transfer-orders.md, docs/memory/erp/erp-credit-limit-and-on-account.md
