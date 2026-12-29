---
name: erp-order-paid-invoice-open
description: What My Invoices, the overdue figures, the late fee and the invoice's payment method say of an order that is paid while its invoice waits for the receipt, and of an order paid at the door
module: cash_on_delivery
---

## What does My Invoices say of a paid order whose invoice is still open?
- Paid, with nothing open: the order has `paid_at` and no part its gift cards left unpaid (`gift_card_short`). The balance and the overdue total leave it out; the ledger, the panel and the statement PDF still wait for the receipt.
- One reader decides it for the reminders, My Invoices and the late fee: `erp_overdue_unpaid_documents()` (`includes/erp/notify.php`).
- Money the account holds unallocated may be that very receipt, so it is set against such invoices before they come off the balance (`erp_storefront_paid_orders_off()`), each currency alone; the held money My Invoices names and the late fee uses is what is left after that (`erp-held-money-named.md`).
- The late fee stops on the day of `paid_at` (`erp_late_fee_order_facts()`).
- An exchange order with its difference open counts with that difference: `erp-exchange-invoice-owed.md`.
- Before (#19218) the invoice read "43 days overdue" beside an order that read Paid.

## Which payment method does the invoice of an order paid at the door carry?
- `KAPIDAODEME` ("Cash on delivery"), from `erp_order_payment_method_code()`, for an order `pg_order_is_cod()` names (#19401). Invoices issued before keep `EFT/HAVALE`.

## When is the invoice of an order paid at the door overdue?
- Architect (2026-12-24, #19404): the due date stays; until the order is delivered the invoice is in no overdue figure and no reminder.
- Architect (2026-12-24), two waits, no number of their own: not sent, at most `PG_PICK_WAITING_DAYS` (90) from the order date; sent, no delivery recorded, at most `PG_SHIPMENT_TRACKING_DAYS` (60) from the day the last parcel was sent, as no carrier is asked after that. A parcel that came back stays out until its wait ends or the order is cancelled.
- `pg_order_cod_on_road()` is the rule (pure, `includes/fn/cash_on_delivery.php`), `pg_order_cod_on_road_sql()` its SQL twin: cash on delivery, unpaid, complete or exported, not announced as delivered (`pg_delivery_told_order_sql()`) and not delivered at every address as the orders list reads it.
- Known: a shop that never records a delivery sees such an invoice as overdue 60 days after sending. Goods marked sent without a tracking number, and goods of a shop without shipping, have no sent day: their 90 days run from the order date.
- `erp_aging_invoices()` reads it: such a row past its due date has `on_road` and 0 days, so it stands under "not due" in Aging, the dashboard, the API's reports, the reminders and My Invoices. The menu count and the Workspace's counts read it in `pg_erp_overdue_where_sql()`.
- Nothing is hidden: under the overdue figures of the ERP dashboard, Aging and Invoices › Overdue, "{n} cash on delivery invoices on the road" opens them (`filter=on_road`, `erp_on_road_line_html()`).
- Invoices shows "Payment on delivery" in place of the days late; Edit Invoice says why no reminder goes out (phase `on_road`); the cash forecast expects the money today.
- Once delivered and not paid, the days late count from the due date. The late fee counts from the delivery (`pg_order_cod_owed_from()`), the day the order was announced as delivered: a spare part sent later does not move it (`order-sent-in-parts.md`).

Tests: `tests/erp_order_paid_or_on_road_test.php`.

Related: docs/memory/commerce/cash-on-delivery.md, docs/memory/erp/erp-storefront-hunt.md, docs/memory/erp/erp-overdue-reminders.md, docs/memory/erp/erp-late-fee.md
