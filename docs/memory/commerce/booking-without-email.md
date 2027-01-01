---
name: booking-without-email
description: A booking made by phone without an e-mail address: whose contact it is (number and whole name), for the Customer card, the export, the erasure and the passive contacts rule
module: booking_phone_person
---

## Whose is a booking that holds only a name and a phone number?
- The contact with that number in any of its three phone boxes and the same whole name: `pg_booking_phone_fit()` in `includes/fn/booking_phone_person.php` (loaded with `require_once`). The number alone is no answer, as a family shares one; a first name alone neither.
- Numbers compare by their national digits (`pg_phone_search_national()`), seven at least, however each is written.
- A booking with an e-mail address is never found this way: its address and name say whose it is (`core/contact-of-person.md`), also an address that went in a merge (`core/merged-contact-bookings.md`).

## Who asks?
- Edit Booking's "Customer card" (`pg_booking_agenda_contact_id()`), after the address and the account.
- Edit Contact's Bookings card and the contact group rules about bookings, for many at once (`pg_contact_bookings_contact_ids()`): past five numbers `pg_booking_phone_contacts_of()` reads the contacts once.
- The export and the erasure: `booking_ids` of `pg_privacy_erase_scope()`. Before, the erasure screen did not name such a booking and it kept the name, the number and the notes.
- The retention rules' facts and the passive contacts rule (`pg_privacy_rule_activity_checks()`): a patient who only books by phone was taken for a passive contact.

## Which text messages go with a booking?
- `pg_booking_sms_ids()` finds them by reference (`booking:<id>:`), so a guest's, whose number stands on no contact, are exported and erased too (`booking_sms_ids`).

Test: `tests/practice_two_months_test.php`.

Related: docs/memory/commerce/booking-retention.md, docs/memory/commerce/phone-customer-hunt.md
