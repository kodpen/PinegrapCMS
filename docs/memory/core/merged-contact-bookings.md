---
name: merged-contact-bookings
description: A booking made with the address of a contact that was merged away belongs to the contact that stays: whose it is, the limits, who asks, the personal data request, speed (#24045)
module: contact_booking_addresses
---

## Whose is a booking made with an address that went in a merge?
- Architect (2027-01-01): the contact that stays is found by the addresses of the contacts merged into it too, along a chain of ten merges. Reason: it is the same person, and the booking is still ahead. Before, it stood on nobody's card (#24045).
- An address that stands on another contact's card today is that contact's.
- The name decides, as `pg_contact_of_person()` fits names: the merged contact's or that of the one that stays. A person of another name who shares the address is tied to nobody, or to the account the booking was made with. A booking without a name is the contact's; so is any under an address nobody ever gave a name to.
- Two contacts that each took in somebody with the same address: the name says whose.
- The booking keeps its address; reminders go to the one the person wrote.

## Who asks?
- One function gives the addresses: `pg_contact_booking_addresses()` (`includes/fn/contact_booking_addresses.php`, loaded with `require_once`). `pg_contact_booking_merged_ids()` goes the other way, from bookings whose address no contact has.
- "Customer card" on Edit Booking (`pg_booking_agenda_contact_id()`), the Bookings card of Edit Contact and a flow's contact of a booking (`pg_contact_bookings_contact_ids()`), the contact group rules about bookings (`pg_contact_booking_merged_of()`): one answer everywhere, before the account is asked.
- The trail is read by `privacy_merged.php` alone; `pg_contact_booking_trail()` asks it about many contacts in as many queries as the merges are deep.
- Not asked: the messages and surveys about a booking and the periodic survey, which look among the addresses on today's cards alone.

## And a personal data request?
- `pg_contact_booking_of_found()` puts such bookings into `booking_ids` of the erase scope, which the export and the erasure both read.
- Where people of different names became one contact, a booking in the other's name is neither exported nor erased, as in `merged-contact-followed.md`.
- It still keeps the contact from being passive and counts as a booking ahead (`merged_booking_ids`): it stands on the card.

## How long does it last?
- As long as the merge's lines in the audit trail; then the booking is nobody's again.

## How fast is it?
- No index finds a delete line by its address: reading the trail whole took 1 s. `pg_privacy_old_lines()` takes the kept numbers of `pg_contact_since_deleted()` and reads their lines alone.
- 200,000 contacts, 300,000 audit lines (680 MB), 15,000 deleted numbers (MariaDB 10.11), median before and after: the contacts of 200 bookings, 20 of them merged, 17 and 71 ms; 180 without a merge 14 and 13 ms; the Customer card of a booking whose address no contact has 0.1 and 47 ms, of any other 0.2 ms both; the Bookings card's read 0.3 and 0.6 ms. (confirmed 1, 2027-01-01)
- The addresses of 200 contacts, 20 merged: 3.5 ms. A group rule over 2,000 bookings of merged contacts: 1.1 s more, once a request. (confirmed 1, 2027-01-01)
- The first read on a site whose numbers were never kept takes the whole trail once.

Test: `tests/contact_booking_addresses_test.php`.

Related: docs/memory/core/merged-contact-followed.md, docs/memory/core/contact-merge-hunt.md, docs/memory/core/contact-of-person.md, docs/memory/commerce/contact-card-bookings.md
