---
name: water-delivery-hunt
description: Bug hunt of a firm that brings bottled water every week (2026-12-28, #22668): deposits given back before the payment, offices on account, the driver's till; fixed, read clean, left
module: order_part_payment, order_paid_mail, customer_values
---

## Which story was walked?
- Two months of a firm that brings 19 litre bottles with a deposit to homes and offices, on a sandbox with the ERP on: weekly orders, less delivered than ordered, paid at the door, empties taken back, an office on account with a credit limit, a statement, a cancelled order.
- The deposit is an untaxed product the water requires; the door's day and part of day are order form fields; the driver's till is a cash account.

## What was fixed?
All four are one seam: empties go back, their deposit is credited on a return invoice with a refund of 0, and only then the rest is paid.
- The customer's worth, order rhythm, audiences, leads and recovered carts counted the credited deposit as money earned (`customer-value-return-invoices.md`).
- A cancellation or a later return of an office's paid order gave back the whole total and not what was paid (`order-cancel-deposit-owed.md`).
- The "payment received" e-mail named the whole total; nothing left to pay sends no mail (`order-paid-mail.md`).
- The same too high amount for an order paid at the door or by transfer when Payment Received wrote no receipt: the return invoices made by `paid_at` say it.

## What read clean?
- Less delivered than ordered and paid at the door, the receipt taken back out of the till, a bottle sent again, stock after a refund of 0.
- Credit limit, balance, statement, aging, overdue reminder and late fee after return invoices; the open amount in the ERP's mails.
- A deposit whose price rose: a return uses the order's own line price. Reward points are not touched by deposits.
- Store credit for an unpaid order is refused; a paid order's refund and its return invoice count once.
- Reorder, a renewal, the required deposit joining its line's recipient, My Account's order and invoice pages.

## What was left?
- The Referrals report and a referral reward's take-back read refunds alone, so a deposit credited on a return invoice counts as a sale there (`referral.php`, `referral_report.php`); near the rule that a refund of 0 voids no commission (`order-returns-full-commission.md`).
- A remainder the shop closed on an office's invoice still counts as paid in a later cancellation.
- By decision, not faults: one deposit whatever the quantity, a discount and a minimum order that count it (`craft-brewery-hunt.md`); one invoice for many orders (#20545); a subscription's number raised for one week (#20546).
- Not in the product, wishes: a count of empties each customer holds, a filter of orders by the day asked for, a limit of deliveries a day.
- Not walked: two store places at the month's end, a renewal whose card is refused (hunted before), a phone's delivery list.

Tests: `tests/customer_values_return_invoice_test.php`, `tests/order_cancel_deposit_test.php`, `tests/order_paid_mail_test.php`. Related: docs/memory/commerce/order-return-on-account.md, docs/memory/commerce/shop-paid-at-the-door-hunt.md
