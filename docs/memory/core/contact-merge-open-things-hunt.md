---
name: contact-merge-open-things-hunt
description: Bug hunt of what stays open when a customer's contact is merged, deleted or erased (2027-01-01, #24034): subscription, counter sale, shared invoice, restore, return, late payment, booking
module: order_contact_gone
---

## What was the area?
- A contact merged into another one, deleted or erased while a subscription, a counter sale to hand over, a shared invoice, a cancelled order, a return, an unanswered payment, a booking or a submitted form of it is still open: whether the next step finds its person.

## What was fixed? (#24034)
- An order that became a sale after its contact was deleted stood under a number nobody has: it could not be invoiced and was missing from "Orders without an Invoice". A renewal, a replacement or exchange, a payment that came late and Restore Order ask for the buyer's contact now: `order-contact-gone.md`.
- A late payment of an order whose account was deleted gave the folder access to the number that is gone. It is a guest's order now (`commerce/payment-return-keeps-customer.md`).
- A late payment of an erased person's order opened an account named after what the erasure left of the address, and mails were tried to it. Neither happens now.
- "Still to come for the person" on Erase Personal Data did not name goods sold at the counter that wait for their hand-over (`erased-public-addresses.md`).

## What was tried on a sandbox and held?
- One person with everything open at once, then merged, deleted or erased: View Order, the return, the subscription, the booking, the contact, their lists and prints opened; the renewal, return reminder, membership, overdue, mail, campaign, profit and API sync jobs ended without an error.
- An invoice of several orders before a merge, and one of both contacts' orders after it: one account, the contact that stays names it.
- An erasure ends the subscription, and a restore or a cancel of the erased person's order tries no mail. The account's subscription is there once after a merge.

## What was only read?
- Two merges at once (one lock, rows read again under it), the phone number of a conversation after a merge, proposals and flows that name a merged contact.

## What was left?
- Cancelling a sale that came with a merge takes points, folder access and membership days the account never got from it: #24044, needs a decision.
- A booking under the address that goes with a merge belongs to no contact: #24045, needs a decision.
- An erased person's cancelled order without an invoice, restored: nobody can invoice it, as the erasure leaves no buyer.
- Nothing merges two ERP accounts: two contacts with an account each are not merged.
- Not tried: a real payment service, My Account in a browser, a deleted form with a fee, billing details asked on the Order Preview (the checkout's own contact rule was read).

Tests: `tests/order_contact_gone_test.php`, `tests/payment_return_keeps_customer_test.php`, `tests/privacy_public_addresses_test.php`.

Related: docs/memory/core/order-contact-gone.md, docs/memory/core/contact-merge-hunt.md, docs/memory/core/contact-delete-refusals.md
