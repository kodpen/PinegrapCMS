---
name: contact-of-person
description: pg_contact_of_person(): which contact a person is when several share an e-mail address, by the name and account a booking or form holds; who goes along when one of them changes the address (#19070)
module: contact_of_person
---

## Which contact is a person among those of one address?
- `pg_contact_of_person($address, $name, $user_id)` in `includes/fn/contact_of_person.php` (loaded with `require_once`): the contact with the name, the account's own before the others; else the account's own; else the oldest, as `pg_contact_of_address()` answers.
- The name goes before the account: a mother books for her daughter from her own account.
- Which names fit, in any order, alphabet or spelling: [[contact-of-person-names]].
- Nobody of that name still gives a contact: a booking or form makes none of its own.

## Who asks it?
- A booking's messages (`pg_booking_message_send()`), the person of a flow about a booking (`ws_flow_mail_person()`), surveys about a booking or a queue number (`pg_feedback_record_facts()`), a form's "New customer" step (`ws_lead_contact_find()`, its first and last name fields).
- Edit Booking's "Customer card" (`pg_booking_agenda_contact_id()`), marketplace orders (`mp_order_contact()`), new mail conversations (`ws_mail_ingest()`) (#19669).
- A list of bookings asks for all its addresses at once: `pg_contact_of_person_rows()`, then `pg_contact_of_person_pick()` a booking.
- Whoever has only an address asks `pg_contact_of_address()` ([[contact-of-address]]).

## Who goes along when one contact moves to another address?
- `pg_contacts_going_along($rows, $contact_id)`: the contact and those not told apart from it, as guest orders and forms make a contact each.
- Told apart (`pg_person_told_apart()`): by first names only. The last name says nothing: a family shares it, a marriage changes it. A missing first name, an initial and a second name ("Ayşe Nur", "Nur") tell nobody apart; a mover without a name still leaves a family of several people.
- Used by `pg_eap_confirm()` and by a signed-in member's change on Email Preferences ([[member-moves-shared-address]]).

Test: `tests/contact_of_person_test.php`.

Related: docs/memory/core/contact-of-person-names.md, docs/memory/core/contact-of-address.md, docs/memory/core/family-shares-address-hunt.md, docs/memory/core/email-preferences-address-proof.md
