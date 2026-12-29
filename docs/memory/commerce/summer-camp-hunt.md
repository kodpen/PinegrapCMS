---
name: summer-camp-hunt
description: Bug hunt of a summer camp (2026-12-25): one-week turns as events, two children in one order, a waiting list, reminders, a late bus, erasure of a parent; fixed, read clean, left
module: privacy, calendar_event_changed, mail
---

## Which story did the hunt walk?
- Six one-week turns of 40 places, each a calendar event sold through one product whose form, per quantity, holds a child's answers (health, photos, who may fetch the child). A parent with two children in two turns, a grandparent who pays, names with Ł, Ş, Ż, ć, a full turn, a cancel, a late bus, a request for the data and its deletion.

## What was fixed?
- A person who had bought anything could neither be exported nor erased (Privacy centre): `pg_privacy_erase_scope()` read a value it never set, and the query of the ERP accounts broke. Found by the food bank's hunt too, whose lines are used (#20538).
- After an erasure the bell's "new order" line kept the buyer's name: `_pg_privacy_erase_apply_orders()` empties `notifications.user` of those orders.
- Two places on one date, by two lines or two orders, brought two equal reminders. `pg_calendar_event_message_waits()` skips a "Calendar Event Reserved" message timed from the event's start or end while the same contact and address still wait for that profile's message on that date.

## Why is the contact part of that check?
- A due reminder is cancelled when its contact holds no place on the date (`online-talk-hunt.md`). One address on two contacts keeps two messages, or cancelling one order would silence the other. A message timed from the reservation itself still goes for each.

## What read clean?
- Two turns in one cart on a phone, a form per child, offers, foreign letters on the order, tickets, door list and its CSV, places capped to those left.
- A full turn's request for a place, and its one mail after a cancel. Payment Received on a bank transfer: "Paid" and one mail.
- Notify the people who reserved: one mail a buyer, before and now; the waiting reminder moved with the start.
- Receipts and staff mails hold no health answers.

## What was left?
- A flow starts a run for each order line; its reminder came twice and now goes once a date (`workspace/workspace-flows-email-record-person.md`).
- A record made by Submit Form cannot name the reserved date: a product for each turn, with the turn as fixed text, does.
- A product's form checks no age against a group; a designed form has rules.
- The staff copy of a receipt in Communication › Sends keeps the buyer's name after an erasure.
- The checkout's marketing box starts ticked: decided (#2431).
- Known before: the paid part of an offline order (`#19160`, `#19209`), moving an order line to another date, a name on a placed order (#19161).
- Not walked: deposit and rest, half a price paid back, photos, certificates, the letter for next year, separated parents.

Tests: `tests/privacy_erase_order_bell_test.php`, `tests/privacy_erase_test.php`, `tests/calendar_event_changed_test.php`.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/commerce/event-changed-notice.md, docs/memory/commerce/event-tickets-waiting-list-requests.md
