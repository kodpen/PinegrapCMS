---
name: workspace-shared-rules-on-write
description: Shared rules a Workspace change (and the API for calendar events) asks when it writes tracking numbers, deletes a contact or saves an event: parcels recorded meanwhile, who holds it, the bell line
module: calendar_event_waits, calendar_event_back, contacts
---

## What happens to a parcel recorded while an order's Tracking Numbers are being applied?
- It stays. `ws_change_write_order()` sends the numbers the proposal was laid against (`$record['__tracking_numbers']`) as `tracking_numbers_shown`, as View Order does, so `pg_shipment_prune()` removes only those (#20110). Before, a parcel an import, the API or View Order recorded between the check and the write was removed.
- The answer names such a parcel in one sentence (the writer's `notice`: the card and the answer, by the reader's right, [[workspace-change-said-by-right]]).

## When does a proposal to delete a contact get refused?
- When a user account or an ERP account holds the contact, or a finished order of it has no invoice yet (#22804; its number is told to the asker alone): `ws_change_delete_blocked()` asks `pg_contact_delete_refusals()` when the proposal is made and when it is applied, and `ws_change_write_contact()` asks again before the DELETE. The sentences are the shared ones of Edit Contact (#19128).

## Who hears of a calendar event saved unpublished by a proposal or the API?
- Those who may publish it, by the bell line "Event waits for being published": `pg_calendar_event_waits_saved()` runs after the write in `ws_change_write_calendar_event()` and in the create, update and delete of `api/resources/calendars.php`, as in Add Event and Edit Event (#19624). The person is the one the change is written for; for the API it is the application's owner.
- Where a move clears the cancelled dates, or the event is deleted, `pg_calendar_event_back_forget()` drops who was kept of them.

## Who may change or delete a published calendar event by a proposal?
- A proposal keeps Edit Event's rule for a published event: roles above User, and a User with the publish right. `ws_change_event_published_refusal()` is asked in `ws_change_check()` and again by the writer.

Tests: `tests/workspace_shared_rules_on_write_test.php`.

Related: docs/memory/core/contact-delete-refusals.md, docs/memory/ui/bell-event-waits.md, docs/memory/commerce/order-save-ship-lock.md
