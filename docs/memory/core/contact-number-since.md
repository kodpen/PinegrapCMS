---
name: contact-number-since
description: Since when a contact number is today's holder's: a reader of a person's records leaves out what was made before that day, and such a record takes nothing from today's card; lists, limits, speed
module: contact_number_since
---

## Which records under a contact number are today's holder's?
- Architect (2026-12-30): those made since the number is theirs. A record from before the last `delete` line of the number belongs to whoever had it then, and every reader that shows, sends or counts a person's records by their number leaves it out.
- Architect (2026-12-31): the line of an erasure that deleted the contact counts as such a line, by the `contact_ids` in it, those already in the trail too (`pg_contact_since_erased()`). It names nobody, so it is always another holder's. One not finished counts once `deleted` says the contacts went.
- What a merge may have brought and cannot be told apart is left out too: the rows an erasure leaves out (`deleted-contact-old-number.md`).
- A number never given again answers 0 and is read as before. So does one whose every line is of the holder themselves: same address, no other name.

## How does a reader ask?
- It never writes the condition itself (`includes/fn/contact_number_since.php`).
- `pg_contact_since_sql($table, $contacts, $alias)`: the ` AND …` of a query, '' when no number in it was given again. `$contacts` is an id, a list, or null for a query over everybody.
- `pg_contact_since_rows($table, $rows)`: rows already read, `contact_id` 0 where the record is not the contact's.
- `pg_contact_since_holds($id, $at)`: one record's day. `pg_contact_since($id)` and `pg_contact_since_list($ids)`: the day itself.
- The day's column of each table is that of `privacy_old_numbers.php`; a row without a day is left out.
- A fee order (a form's fee, a booking's deposit) has `order_date` NULL until it is paid; the payment writes the day with the status. Until then `pg_contact_since_rows()` takes the day of its submission or booking, by the order's `id`.
- A new reader is added to `_contact_since_readers()` in `tests/contact_number_since_test.php`, by file and function.

## What does a record take from its contact's card?
- Architect (2026-12-31): a record of an earlier holder takes nothing from today's holder's card. Where the record holds an address or name of its own, that is used; where it does not, nothing is sent, and the log or record the place already has says why.
- `pg_contact_since_of($table, $id, $contact_id)`: the contact a record may be read with, 0 when it is an earlier holder's. No extra query for a number never given again.
- `create_auto_email_campaigns()` is told the record in `record`, `array($table, $id)`; it asks once for every caller.
- A place that reads a card by a record's contact number asks, or stands in the closed list of `tests/contact_card_readers_test.php`; a new one turns the test red.

## Which rows does a reader keep all the same?
- A marketing refusal: it goes on stopping mail and SMS under the number. A permission does not go on.
- What only prints a record's `contact_id`, and what writes.

## What is kept between requests?
- `config_text` `contact_numbers_deleted`: the numbers with a `delete` line, up to the audit line named first in it; the next read takes the later lines only. It holds numbers, no person. Emptied, it is built again.

## What can it not find?
- A number whose contact the passive contacts rule deleted: the rule's line names no number.
- A number given again before the audit trail existed, or whose delete line is already gone: read as one holder's.
- Once the retention empties a line, its name is gone, so a person who got their own number back counts as a new holder.
- A score or figure stored earlier changes at its job's next pass.

## How fast is it?
- 100,000 contacts, 420,000 audit lines, 20,000 numbers with a delete line, 200 given again (MariaDB 10.11): the first read 0.94 s, later ones 0.04 s; one number under 1 ms, 1,000 numbers 9 ms. (confirmed 1, 2026-12-31)
- The erasures' lines are read once a request: 57 ms with 10,000 of them, the next number 0.3 ms. (confirmed 1, 2026-12-31)
- A query over 300,000 orders of everybody: 0.38 s without the condition, 0.40 s with it. (confirmed 1, 2026-12-31)

Related: docs/memory/core/deleted-contact-old-number.md, docs/memory/core/audit-trail-contacts.md, docs/memory/core/privacy-log-retention.md
