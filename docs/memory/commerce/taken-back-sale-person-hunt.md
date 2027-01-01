---
name: taken-back-sale-person-hunt
description: Bug hunt of what a cancel, a restore, a refund by lines and a return take back from a person: points, folder days, membership, subscriptions, tickets (2027-01-01)
module: order_completion, contact_merged_orders, order_refund
---

## What was the area?
- What a sale gave a person besides goods, and what a cancel, a restore, a refund by lines and a return's refund take back or give again, with the changes of 31 December together (#24064, #24102, #24124, #24125, #24129).

## What was fixed? (PR #24163)
- A refund by lines booked at the moment its order was cancelled: each unit's points and access are taken once (`order-cancel-access-ends.md`). Before, its points could go twice, off points earned elsewhere.
- Two orders of one person that give or take access at the same moment do so one after the other (`order-access-in-turn.md`). Before, days of one of two orders restored at once could be lost.
- The contact that stays in a merge takes the other's longer membership: the cancel of its own earlier order took days off that membership (`order-cancel-merged-contact.md`).
- An order cancelled before a merge and restored after it gave no membership days (same file).

## What was clean when tried on a sandbox?
- A counter sale to a contact without an account, the account linked later with points and folder days of its own: a refund by lines, a return's refund, a second refund of the rest, a cancel after a part refund and a restore take nothing from the account; the membership days go and come back.
- The end of a subscription sold at the counter, and tickets dropped on a counter sale, with and without an account at the sale.
- 655 random walks of up to four orders of one person (site and counter, lines of one to three, a product without an end beside one of 30 days) through cancels, restores, refunds by lines and returns: points, folder and membership stood at what the units still held give.
- 1,123 times the cancel box and the refund box against what the press did, with days passing between.
- Two contacts on one member number; an order and a subscription on one folder; points spent before the cancel; money alone refunded; a guest order whose contact gets an account later.
- The order page's words, My Account's list and the Site Log after each step.

## What was only read?
- An exchange order names the buyer's account itself. The API, an assistant's card and the hourly job call the functions tried here.

## What is known and was left?
- A restore gives a limited access and membership days in full, from today or the end now, though part of them was used before the cancel (`order-cancel-folder-access.md`): no record says what a cancel took.

Related: docs/memory/commerce/order-access-after-sale.md, docs/memory/commerce/cancelled-order-restored-hunt.md, docs/memory/commerce/store-money-returns-hunt.md
