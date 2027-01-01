---
name: instrument-shop-hunt
description: Bug hunt of an instrument shop that rents, repairs and sells, one school year (2027-01-01): a running rental met by an erasure or a retention rule; fixed, read clean, not tried
module: subscription_first_orders, privacy_retention
---

## How was the year walked?
- A sandbox (MariaDB, PHP 8.6, ERP and automatic receipts on) by the program's own functions with a moved clock and a stand-in for the charge, then the screens at 1,440 and 390 px, light and dark. A dump was searched for the names after the erasure.

## What was wrong (#24197)?
- After an erasure the bell kept the name of a customer who had paid or answered a quote, the words of a WhatsApp message and the address of an e-mail that failed (`core/privacy-erasure-bell.md`).
- The "Orders" retention rule emptied the first order of a running quarterly or yearly rental: the next renewal charged the card for an order of "Deleted customer" with no address (`core/privacy-running-subscription.md`).
- The "Passive contacts" rule erased a customer whose yearly delivery was skipped once, and ended the running rental.
- A child erased as the recipient of a grandparent's order: the rental's next orders had no address.
- The "Orders" rule emptied an order that waited for its invoice, which could then never be issued (`core/contact-delete-refusals.md`).

## What read clean? (confirmed 1, 2027-01-01)
- Rent and deposit in one order with the child's name, sent to the school; the larger size, a skipped month, a refused and a new charge, a rent raised with notice: amounts, answers, address, orders, invoices, receipts, till and account agree.
- The rental product put in the bin or deleted: the rental goes on. Its first order deleted by staff: the renewal waits and says so.
- The repair's quote signed by its link, its invoice, a held deposit beside it on the account, Aging, the dashboard and the erasure screen.
- The violin bought at the counter and the rental cancelled: stock, till and account.
- A school: three orders on account on one invoice, a transfer 3.00 short closed as a small remainder, four of thirty brought back before and after the payment, and all brought back.

## What is so by design?
- A product that requires another (a deposit) is no choice in a subscription's change, so a rental that asks for its deposit this way changes size by a new order.
- No rental record: which instrument is out is read on the Subscriptions list and the orders.
- A hold at the web checkout does not stop the counter (`stock-holds.md`).

## What was left?
- The orders rule does not ask whether an order holds a ticket of an event still to come; an order placed a year or more before its event loses the buyer's name. Read only.
- Not tried: a real card service, so neither the deposit's refund to the card nor the card page; a delivered e-mail; two browsers on one used instrument; goods out on approval; the hand-over between employees (read: `core/user-hand-over.md`, the answer of a quote); My Account as a page; MySQL.

Related: docs/memory/commerce/rental-shop-hunt.md, docs/memory/commerce/music-school-hunt.md, docs/memory/erp/repair-counter-to-warranty-hunt.md
