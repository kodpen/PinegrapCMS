---
name: contact-group-joined-once
description: The "joined a group" campaign profile mails an address once when the person has several contacts (a file imported again, a form of somebody on file); who still gets the mail, what flows hear
module: contact_group_joined_once
---

## Who gets the "joined a group" mail when a person has two contacts?
- The address once. A contact put into the group is left out when another member of the group with the same address was mailed: one there before, or one added earlier in the same change (`pg_contact_group_first_joins()`, pure).
- A member who takes no mail of the group (opted out, or the list left) was never mailed and holds nobody back: a person who says yes now through a new contact gets the mail. With transactional profiles only, every member counts as mailed.
- A contact without an address is left as it is.

## Where?
- `includes/fn/contact_group_joined_once.php`, called in `pg_announce_listeners()` (`includes/fn/events.php`) before `pg_contact_group_joined_heard()`. It covers every door: imports, forms, orders, the API, a rule pass. Members are read 500 joins at a time, and only while an enabled profile follows the group.
- Webhooks, and flows started by "a contact joins a contact group", still hear every contact.

## Why?
- "Import all contacts" is the import's default: a corrected file imported again thanked everybody a second time, and so did the stand's form for a person already in the imported list (#19087).

## Tests?
- `tests/contact_group_joined_once_test.php`.

Related: docs/memory/core/contact-import-group-joins.md, docs/memory/core/auto-campaign-group-opt-out.md
