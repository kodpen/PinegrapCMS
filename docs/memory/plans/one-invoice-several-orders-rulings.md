---
name: one-invoice-several-orders-rulings
description: Plan one-invoice-several-orders, rulings made while OI3-OI8 are written: one order of a joint invoice paid apart, a part payment, cancel and return, the rate; the e-document's are in its own file
---

## Why this file?
- The plan's two files are full. These rulings bind the steps named. Each step's PR writes its own into `erp/invoice-several-orders.md`, and OI10 deletes this file with the others. The e-document's rulings: `one-invoice-several-orders-edoc.md`.

## One order of a joint invoice is paid apart? (OI3; Architect, 2026-12-31)
- Tried on a sandbox, orders of 120, 240 and 410 on one invoice of 770: Payment Received for many orders with a till asked 770 of each; saving the first wrote a receipt of 770, closed the invoice and marked that order alone paid. Without a till the order became paid and the invoice stayed open at 770.
- A person's record is refused in one sentence: the order is on invoice X with other orders, the payment is written to that invoice. So on the order's screen, in the bulk action, on the Workspace card and on the API's general "paid" route, there with a fixed error code. The bulk action asks no amount of these and counts them among the rest with the reason.
- Money a payment service reports has come and is never refused: that order alone becomes paid, the invoice stays open and no receipt is written by itself, as for an order on the customer's account (`erp/erp-auto-receipt-on-payment.md`). The order's ERP card says a receipt of that amount is to be written to the invoice, until one stands there. Reminder, late fee and credit limit ask at most the unpaid orders' amount.
- A part payment is the invoice's: until it is paid in full its orders show nothing received. Paid in full marks the remaining orders paid; one a service paid is left as it is.
- Not taken: a receipt of one order's amount on the joint invoice that marks that order paid. Every part payment would then need an order's name, which the receipt screen does not ask.
- Red test first with the three orders above.

## Cancel, return and the rate? (OI4, OI7)
- Cancel and return are in the plan: OI4 makes them true, since the code before it freed the header's order alone and a return line named no order.
- An invoice in another currency takes the invoice day's recorded rate, else the last before it; it is refused only where no rate is recorded.
