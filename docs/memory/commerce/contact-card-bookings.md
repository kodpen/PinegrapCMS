---
name: contact-card-bookings
description: The "Bookings" card of Edit Contact: whose bookings it lists, who sees which rows, the order, the short list with the rest folded, when there is no card
module: contact_bookings
---

## What is the card?
- `pg_contact_bookings_card()` (`includes/fn/contact_bookings.php`, loaded by `edit_contact.php`), between Order rhythm and Scores. A row: the service (opens Edit Booking), its state, when, with whom, and the room or device it took, also one kept from customers: two bikes rented for the same hours were two equal rows (#22973). One query more, only when a row took something.
- Why: the reception looked a customer up and saw their orders and scores, but had to search the agenda month by month for their appointments.

## Whose bookings are they?
- Those whose "Customer card" on Edit Booking is this contact: `pg_contact_bookings_contact_ids()` answers for all candidates at once by the rule of `pg_booking_agenda_contact_id()`, so the two screens never disagree (a test compares them); a change of that rule is made in both. Relatives who share an address each have their own; of two contacts of one person the bookings stand on one.
- Candidates: the contact's e-mail address and those of the contacts merged into it (`core/merged-contact-bookings.md`), its accounts, and bookings with a phone number and the whole name alone (`pg_booking_ids_by_phone()`).
- A rule of a contact group about bookings takes the phone bookings through the same function; with an address it matches more widely, every contact of it ([[booking-group-rules]]).
- After a refused save the stored address counts, not the typed one.

## Who sees which rows?
- The bookings screen's own rule: `pg_menu_bookings_open()` for the card, `pg_booking_agenda_user_scope()` and its SQL for the rows. Roles 0-2 see all, a role-3 staff member the bookings made with them ("No booking with you." when there is none), anybody else no card.
- A site that never had a bookable service shows no card; one whose services are all switched off still shows the past ones.

## In which order, and how many?
- Ahead first (requested or confirmed and not over), the next one on top; then the past and cancelled ones, the newest first.
- Five rows, the rest under "Show N more". At most 200 are read, the newest by start; past them a line leads to the bookings screen.
- A visitor's unfinished hold is not listed. Cancelled rows go after 400 days ([[booking-retention]]).

Test: `tests/contact_bookings_test.php`.

Related: docs/memory/commerce/booking-without-email.md, docs/memory/core/contact-of-person.md, docs/memory/ui/booking-agenda.md
