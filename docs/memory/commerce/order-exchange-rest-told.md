---
name: order-exchange-rest-told
description: What the buyer of an exchange order that costs more than its return reads: the return's part and the rest to pay on the page, in the receipt mail, on the sheet and in the API; when it counts as paid
module: order_follow_names, transfer_buyer_account
---

## Where does the buyer read what is still to pay for an exchange?
- While the difference is open (`pg_order_exchange_due()`), the notice above the order says "Paid by a return: 14.00" and "Awaiting 1.00 (exchange difference)" under "Exchange for order #…". The page draws it and not the layout, so a design saved earlier has it. Before, page and mail named the full total alone, and a buyer could pay it a second time (#22677).
- Order page: the order view widget and the classic page, both through `pg_order_follow_buyer_html()`.
- Receipt e-mail, designed, classic and plain text: `pg_order_exchange_mail_html()`, in plain text `pg_order_exchange_mail_lines()`. A guest has no order page, so the mail says it all; it names the first order by its plain number, without a link.
- Order summary sheet (`order_invoice_print.php`): the rows "Paid by a return" and "Still to pay" under the total.
- Bank account box (`transfer-buyer-bank-account.md`): it was missing for such an order, since its `paid_at` is set; it now stands with "Amount to pay" 1.00 and without the days, as the job that cancels unpaid transfers leaves it alone.
- Storefront API, the customer's order: `payment.amount_due` is the difference, and `payment.paid_at` is null while it is open. It names neither the return's part nor the first order (`api/api-follows-order.md`).
- The customer's reminder of an overdue ERP invoice asks for the difference, not for the invoice's open amount, which holds the return's part until its return invoice is issued.

## What does the customer's list of orders say?
- Under the total, "4.00 to pay" (#22749): `pg_order_exchange_to_pay_text()`, the amount the order's page asks for (`pg_order_exchange_due()`). Only an order with an open difference costs a query.
- The classic My Account page has it inside `total_info`, so a saved classic layout has it too; the designer's order history section under the total. A designed list with rows of its own has it in brackets after the total (`__order_total`), as it has no element for it.

## When does the order page's timeline say "Payment Received"?
- For an exchange once `orders.gift_card_short` is 0: `pg_sw_order_paid_step_ts()`. Its `paid_at` is the day the order was made, whatever is open. An exchange of the same price, a cheaper one and one paid since read as before.
- A card payment beside gift cards that fell short did arrive, so that step stays.

## What does a payment ask for while the difference is open?
- The difference alone: Payment Received, `POST /orders/{id}/payment` (`part` `gift_card_short`) and the mail that follows. No page lets the buyer pay a placed order online.

## What is left?
- Architect (2026-12-28): the "order received" text message keeps the total.
- The ERP invoice stays open by the return's part until staff issue the return invoice (`order-exchange-press.md`); what its buyer is asked for is the difference: `erp/erp-exchange-invoice-owed.md`.

Tests: `tests/order_follow_names_test.php`, `widgets_lists_order_hunt_test.php`, `transfer_buyer_account_test.php`, `order_short_asked_test.php`, `api_storefront_account_test.php`.

Related: docs/memory/commerce/order-follow-named.md, docs/memory/commerce/order-rest-goods-back.md, docs/memory/commerce/order-exchange-press.md
