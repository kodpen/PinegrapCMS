---
name: number-names-counted
description: "A record that carries another person's name is never taken by the phone number alone in a personal data export or erasure; what the tick, a retention rule and a WhatsApp profile name do"
module: privacy_numbers
---

## Whose is a record that carries another name?
- Architect (2026-12-31): a record without a contact and an account that carries another name is never taken by the phone number, not even with the tick set. It is not in the copy, not erased, and counted (#23939).
- Such a name makes the number shared for that request, as a contact with another name does (`shared-phone-number-tick.md`). Names are compared by `pg_privacy_name_fold()`.
- The person's names are their contacts', those ticked, and for one person at an address the name its records carry. Without any name, one name on a number's records asks nothing; two do.
- A text or WhatsApp message goes by the name on the order, form or booking it is about (`about_name`, `pg_privacy_message_owners()`).

## What is said?
- "Who is meant?" does not open for a number and no name is listed. The line beside the tick says how many records stand under another name (`named`); with nothing to tick it stands alone, as on a request's Answer tab. It promises no search: Ctrl+K and the lists find a contact, an order and a booking by phone, not a queue number or a message (`ui/phone-search-places.md`).
- The erasure's audit line counts them in `left` and marks the number, also with the tick (`pg_privacy_number_left()`).

## What of a caller that cannot ask?
- The passive contacts rule takes neither these nor what carries the number alone. It counts both in `left` of its audit line and marks the number at once (`pg_privacy_shared_mark()`, `shared-marked-at-once.md`), before the next contact is judged: two contacts of one number in one run, or in the next round, both leave its records.
- The mark at the end of a round (`pg_contact_left_behind()`) comes on top.

## Is a WhatsApp profile name a name?
- No (architect, 2026-12-31): people write it themselves, a nickname or a company. Counted as a name, their own messages would stay unerased.
- It is a sign. A message without a contact is the person's when its profile name is one of their names, or was seen in messages tied to their contact. One seen in the messages of two living contacts is a sign for neither: it waits for the tick (`pg_privacy_number_profiles()`).
- Any other profile name makes the number shared. Those messages wait for the tick and go with it; the line says how many they are (`profiles`). An empty one changes nothing.
- The name on a WhatsApp conversation in the Workspace is a profile name too (`conversation-by-number-owner.md`).

## Does an ERP account's name count?
- No (architect, 2026-12-31): it is mostly a company's. It is no person at an address and opens no question, also behind a message about the account. The account is neither given out nor changed, and the screen says it was left out (`privacy-person-accounts.md`). This is not a finding.

## How fast is it?
- The names stand on rows that are read anyway; the messages of the person's contact are read once more, and only when a profile name is in doubt. A number another record makes shared needs no look through the contacts.
- The passive contacts rule in its 5 seconds, 195,000 contacts and texts, 100,000 orders (MariaDB 10.11, before and after on one machine): a number two contacts share 29 contacts before, 50 and 51 after (the second no longer takes what the first left); a number of one person 26 before, 25 after; a number with another name and another profile name on it 26 before, 89 after. The marks at the end of a round 0.1 s before, 0.5 s after where numbers are shared. (confirmed 1, 2026-12-31)

Tests: `tests/privacy_tied_records_test.php`, `tests/privacy_left_behind_test.php`.

Related: docs/memory/core/shared-phone-number-tick.md, docs/memory/core/address-names-counted.md, docs/memory/core/tied-record-goes-by-owner.md
