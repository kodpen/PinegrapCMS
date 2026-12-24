---
name: family-shares-address-hunt
description: Bug hunt of a family of four who share one e-mail address and one phone (2026-12-23, #19070): whose contact, booking and message each thing becomes, what read clean, what was left
module: contact_of_person
---

## What does the shop hold for four people with one e-mail address?
- A contact for each guest order and each registration, so one person may have several and no two people are made one by themselves. An account's e-mail address is unique: one of the four has the account, the others buy as guests or with an address of their own.
- By address they count as one customer: the Customers Report (`commerce/customer-value-summary.md`) and an offer's "new customer" and limit per customer (`commerce/offer-same-customer.md`).

## What was fixed?
- The confirmation link of a new address moved every contact of the shared one, the rest of the family included. The contact it names moves now, with the same person's others (`email-preferences-address-proof.md`).
- A booking's messages, its flows and surveys, and a form's "New customer" step took the oldest contact of the address: "Hi Mehmet" on Zeynep's booking, and none at all when Mehmet had unsubscribed. They ask for the person now ([[contact-of-person]]), and so do Edit Booking's "Customer card", marketplace orders and new mail conversations (#19669).
- Walk-in queue, "I have a booking": one phone with two bookings today gave the nearest one, whoever typed the form (`commerce/walk-in-queue-arrivals.md`).
- A signed-in member who changed the address on Email Preferences moved everybody on it (#19094, [[member-moves-shared-address]]).
- Contacts, "Merge" made one contact of people with different first names; it leaves them now (#19096, [[contact-merge-different-names]]).

## What read clean?
- Checkout: a guest's order makes a contact of its own and writes no other. A signed-in buyer's card takes the billing name while "Update my contact info" is ticked (`commerce/checkout-contact-card-update.md`).
- Text messages: a campaign sends one message a number; a stop word, by SMS or WhatsApp, refuses for every contact of the number.
- Membership warnings: two members of one address with one end date get one mail, with different dates one each. Campaigns: one mail an address, with the first contact's name.
- Back in stock, the abandoned cart mail and the surveys' rest of 30 days count by address on purpose: one mailbox is not mailed twice.

## What was left?
- Neither walked nor read: reviews, gift cards, event tickets, courses, the Workspace customer card. What goes by account (points, store credit, wish list, address book, order history) was taken from the earlier hunts.

Related: docs/memory/core/contact-of-person.md, docs/memory/core/contact-of-address.md, docs/memory/core/contact-merge-hunt.md, docs/memory/commerce/guest-becomes-member-hunt.md
