---
name: events-what-is-left-out
description: What no webhook event tells (money given back without a return, a customer merged, erased or deleted on the panel), where the catalogue says so, and the line beside the erase confirmation
module: privacy_webhook_queue
---

## What can a program not learn from an event?
- Money of an order: a payment recorded as arrived or taken back, a refund without a return, a held refund settled as paid, and refunded money that the payment service gives back to the shop later. `GET /orders?modified_since=` lists the order each time. A refund through a return sends `order.return.refunded`. (confirmed 2, 2027-01-01)
- A customer merged, erased in the Privacy centre, or deleted on the panel (the Contacts list and the contact's own screen): `customer.deleted` is sent for a delete through the API alone. `GET /customers/{id}` answers 404; `GET /changes/deleted` does not cover customers and `GET /customers` has no "changed since", so a program reads the list whole. (confirmed 1, 2027-01-01)
- Architect (2027-01-01): new events for both (#24148, #24149) come after the release; until then the catalogue says so. A PR that adds one of them takes its sentence out.

## Where is it said?
- In the event catalogue (`api_webhook_core_events()`), at `order.created` and `customer.deleted`, and at the field `amount` of `order.return.refunded` (`webhook_payloads.php`). The API documentation, `GET /webhooks/events` and the panel's New subscription read them from there. The OpenAPI output does not carry the catalogue.
- A catalogue line is a `lang()` key: a changed one is replaced in the four packs.

## What does staff read when they erase somebody?
- "Programs connected by webhook are not told. Delete this person there too." beside the confirmation of Personal data erasure, and where the answer is written for "Erase and send" (`pg_privacy_webhook_not_told_html()`). Architect (2027-01-01): whoever carries out the request must know it.
- Shown when a subscription listens to an event that can be about a person (`pg_privacy_webhook_may_hold_person()`) and is sent events now, or is switched off but was sent some before (`last_success`): the program still has its copy.
- Not shown with no subscription, with one for the shop's own things alone (products, stock, pages), and once only the answer is left to send. Rules that delete by themselves say nothing: nobody confirms there.
- A new core event counts as a person's until its name is added to the list; `tests/privacy_webhook_not_told_test.php` holds which are not.

Related: [[api-webhook-events]], [[api-deleted-records]], [[personal-data-erasure]]
