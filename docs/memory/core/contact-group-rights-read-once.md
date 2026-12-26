---
name: contact-group-rights-read-once
description: A User's rights on contact groups are read once, not once a group: which functions ask, how long the reading is used, what drops it, queries before and after a screen
---

## How often are a User's rights on contact groups read?
- Once for a list, whatever its length: `validate_contact_group_access()`, `validate_contacts_access()` (`includes/fn/auth.php`) and `pg_contact_form_groups()` answer from `pg_contact_group_rights_of($user_id)`, the user's `users_contact_groups_xref` rows (PR #21554). Before, one query a group, on Contacts three a group. Roles 0 to 2 cost none.
- A new list of groups needs no set read of its own: it calls `validate_contact_group_access()` in its loop.

## How long is the reading used?
- As the folder rights: two seconds (`PG_FOLDER_RIGHTS_SECONDS`), at most 100 users, nothing outlives the request. `ws_person_ask_again()` ends it at once.

## What drops it within the request?
- `pg_contact_group_rights_drop()`: a statement that names `users_contact_groups_xref`, a `ROLLBACK`, a `GET_LOCK`. `pg_folder_rights_drop()` hands it every statement, so the database helpers call one function.
- So a new write to that table goes through `db()` or `db_q()`, never through `mysqli_query()`; the test refuses a file that does. Not dropped by `mysqli_rollback()`: no transaction that ends so writes the table.

## What does a failed read answer?
- No group: `output_error()` ends the request; where it does not, the answer is "no right" and is not kept.

## What differs from the query a group?
- A group id that is not a whole number names no group. The database's answer to one depended on the index it read ("1004.5" could open 1005).

## What did it change? (sandbox, 2026-12-26, a User given every group; queries before to after)
| Screen | 1 group | 60 groups | 300 groups |
|---|---|---|---|
| Contacts | 56 to 48 | 232 to 48 | 952 to 48 |
| Contacts, advanced filters | 58 to 50 | 235 to 50 | 955 to 50 |
| Contact Groups | 39 to 37 | 98 to 36 | 338 to 36 |
| Create Campaign | 42 to 40 | 101 to 40 | 341 to 40 |
| Create SMS campaign | 38 to 36 | 97 to 36 | 337 to 36 |
| Import Contacts | 39 to 36 | 98 to 36 | 338 to 36 |
- Two to three fewer whatever the number of groups: Edit Contact 61 to 58, Create Contact 41 to 38, Edit Contact Group 44 to 41, Campaigns 38 to 36, Create Page 76 to 74, Create Product 83 to 81.
- An administrator: unchanged.

## What still asks one by one?
- `validate_contact_access()`: one joined query a contact, where a list asks it for each contact.
- `validate_calendar_access()` and `validate_calendar_event_access()`: one query a calendar.

Tests: `tests/contact_group_rights_read_once_test.php` (the query beside the reading, every role, user and group, writes in between).

Related: docs/memory/platform/folder-rights-read-once.md, docs/memory/workspace/request-rights-each-step.md, docs/memory/ui/contact-groups-counted-together.md
