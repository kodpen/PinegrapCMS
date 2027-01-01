---
name: bought-access-order-life-hunt
description: Bug hunt of access a customer bought along its order's life (2026-12-31): paid later, refunded, cancelled, restored, renewed, bought twice; what each day opens and each screen names
module: order_membership_back, order_completion, access_ending_mails
---

## What was tried?
- On a sandbox, each step a process of its own under `faketime` that loads `init.php` and calls the shop's own functions (`pg_order_complete()`, `pg_order_paid_steps()`, `pg_order_refund_rights_back()`, `process_order_cancellation()`, `pg_order_restore_cancelled()`): a product with 30 days of a folder and of membership, one that opens when paid, one without an end, a subfolder's.
- Sold twice to one person, paid ten days later, one of two units refunded, cancelled and restored in every order, a never-ending purchase between two limited ones, a subscription and a recurring profile that ended, a guest order.

## What was fixed? (PR #23983)
- A restored order gives again only the access that had not ended before its cancellation (`order-cancel-folder-access.md`, `order-cancel-membership-days.md`).
- A refund or cancel after the kept days were over deleted the access row: the order's page said "Download now", My Account listed nothing. The row keeps the last day now.
- An order's page said "Your membership is open in your account." after the membership had ended (`order-receipt-membership-and-renewal.md`).
- It printed "Start here" for access that had closed with its subscription (`order-access-after-sale.md`).
- My Account named the folder's own last day while a folder above kept it open longer.

## What was clean when tried?
- The folder's and the membership's last day are the same after each refund, cancel and payment; the member leaves and joins the membership contact group with them.
- A second order's days stay whichever of the two is cancelled, and a used-up order takes none of them.
- Access that waits for its payment: listed as waiting, opened once at the payment, counted from that day.
- Edit Contact, Edit User, My Account, the order's page and the closed page name the same day.

## What was only read?
- The learners list, the enrolment day, the API's readers of a folder, the "Access Ends Soon" pass and its flow start.

## What was left?
- The cancel box does not name the folder access: #23989, as `view_order.php` was held by another PR.
- After a skipped delivery access ends before the next charge and no mail says so; the membership warning goes to a subscriber too: #23990 and #23991, which need a decision.
- A cancel followed by a restore on the same day gives the days in full again, counted from that day: no record says what a cancel took (`order-cancel-membership-days.md`).
- A limited order that was restored, then a never-ending purchase cancelled: the end falls back to the days counted from the sale, a few days short of the restored end.

Related: docs/memory/commerce/product-access-grants-hunt.md, docs/memory/commerce/cancelled-order-restored-hunt.md, docs/memory/commerce/membership-one-year-hunt.md
