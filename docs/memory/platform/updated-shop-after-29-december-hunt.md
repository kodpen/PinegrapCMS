---
name: updated-shop-after-29-december-hunt
description: Bug hunt (2027-01-01) of a shop of 2026.4.10 updated to 2026.11.0: what the changes landed after 29 December do with records made before; two faults of Restore Order, the rest clean
module: order_cancelled_before
---

## What was fixed? (PR #24098)
- An order cancelled on 2026.4.10 and restored after the update gave its folder access and membership days a second time.
- Its gift cards stayed expired and nobody was told. Both: docs/memory/commerce/order-cancelled-before-update.md.

## Which old records can there be at all?
- 2026.4.10 has no subscriptions, returns, bookings, flows, likes, leaves or assistant jobs: an old subscription is an order line with a `recurring_profile_id`, an old return a return invoice, an old booking an event reservation on an order line.

## How was it walked?
- The old site filled through its own functions: 33 orders (part and full refunds by amount, with and without invoice, half a return, cancelled by staff and customer, paid and returned through the till, gift card, tax-exempt, marketplace, counter, recurring, tickets, a deleted contact), four shipped designs with 20 forms, ten proposals of an assistant still waiting.
- Updated with the installer's command line; MariaDB 10.11, PHP 8.6, without outside services.

## What read clean when tried?
- A refund by lines after an old refund by amount, then a cancel, then a restore: money, stock and lines add up on 12 kinds of order. Never more goes back than is left.
- The ERP: an old invoice voided, returned in full, paid back in part or whole from the till: refused or restored with a new invoice that takes the old receipt.
- The proposals of the old assistant apply: cancel, restore, tracking number, price, contact, account, event. A stock figure that moved meanwhile is refused as changed.
- View Order for each order, My Account's page for 16. The first general job mails nothing of the past.
- The form step changed no field of the 20 old forms; nine public ones took an answer.
- Contact numbers: without delete lines in the audit trail every old record stays its contact's.

## What of the update itself?
- 119,000 orders with 209,000 lines: 8.5 s. A second run changes only its known marks (0.8 s).
- Two copies killed ten times, last between the steps 11.0.461 and 11.0.465, then let run: the same schema and rows as one clean run but for clock values and the mark of a second pass. Right after a kill the next start can answer "locked" until the database ends the cut statement.

## What was not tried?
- A real payment service: refunds were booked with a made-up reference, and a payment open while the update runs was only read.
- An old page layout with the checkout on a site without a billing page (`commerce/order-preview-asks-billing-hunt.md` walked a layout file), an old form inside another shared component, MySQL.

Related: docs/memory/platform/first-week-on-an-updated-site-hunt.md, docs/memory/release/upgrade-test-from-tag.md, docs/memory/commerce/cancelled-order-restored-hunt.md
