---
name: tied-record-is-a-sign
description: An address or a phone number counts as shared in a personal data request when a record of it is tied to another living contact or account with another name; what is no sign, where it is read
module: privacy_tied_records, privacy_numbers
---

## Is such a record a sign that the address or number had another holder?
- Architect (2027-01-01): yes, where its living contact or account has another name. The number is shared for that request (its tick, never set by itself), an address asks "Who is meant?" and lists that one by the name alone. Whose the record is says `pg_privacy_address_owners()`; the signs are read by `pg_privacy_tied_signs()` and `pg_privacy_address_signs()`.
- No sign: a record in the person's own name, the cashier of a counter sale, a contact that is gone.
- Orders and bookings are no sign for a number: they are not looked up by one.
- Once shared, a site chat goes by its account and name, and what names nobody waits for its tick. A caller that cannot ask leaves it and counts it.
- An address or number whose records an erasure left is marked (`address-shared-once.md`).
- Nothing on a record or a contact that tells of another holder: no question, as before.

## How fast is it?
- Finding a person with the signs read: 52 ms before, 75 ms after (100,000 contacts and as many rows in five tables, MariaDB). (confirmed 1, 2027-01-01)

Tests: `tests/privacy_tied_records_test.php`.

Related: docs/memory/core/tied-record-goes-by-owner.md, docs/memory/core/shared-phone-number-tick.md, docs/memory/core/address-names-counted.md
