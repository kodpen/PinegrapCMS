---
name: tied-record-goes-by-owner
description: A personal data request or retention rule never takes a record tied to another living contact or account by an address or number alone, also when one contact has it
module: privacy_tied_records
---

## Whose is a record that is tied to a contact or an account?
- That contact's or account's while it exists. An e-mail address or a phone number alone never takes it for somebody else, also when only one contact carries that address or number today (architect, 2026-12-23, `personal-data-request-one-person.md`; #23900).
- Export, erasure, a request's Answer tab, "Send a new link" and the retention rules follow it alike.
- Still taken by the address: a record that names nobody, one tied to a contact that is gone or was merged away, and one an earlier holder of the number left (`contact-number-since.md`). One without a day stays with whoever has the number.
- A tie of the person's own decides first: a record with their contact and another's account is theirs.
- A booking or a request that carries the person's name is theirs, whoever's account made it.
- Such a record says that the address or number had another holder: `tied-record-is-a-sign.md`.

## Which lookups follow it?
- `pg_privacy_whose($found)` says whom a lookup asks for: the people ticked, or the one person (`one`). `pg_privacy_address_where()` takes it, and for one person gives the plain condition without the tied records (`includes/fn/privacy_tied_records.php`). A new lookup passes it, never null.
- How a table says whose a row is: `pg_privacy_address_owners()`.
- A message goes by the record it was sent about (`about`: the reference of a text or WhatsApp message, the source of an e-mail; `pg_privacy_message_about()`). A new kind of reference gets its line there. One about an order or a form counts only when it went to that record's own address or number: a guest's ticket goes to somebody else.
- With a shared number the same messages go by their contact too, without the tick.

## What of a field, a revision, a document's e-mail?
- A submission or order tied to somebody else keeps the address it carries of its own sender or customer (`pg_privacy_sender_fields()`). A field that names a further person (a second parent, a referee) still loses its value.
- Its revisions go only when they hold the address in such a further field.
- An invoice's, quote's or receipt's e-mail and a reconciliation letter stay with the account that carries the address and is another living contact's (`pg_privacy_tied_accounts()`; whose an account is says `includes/fn/contact_account.php`).
- The audit trail's lines about another living contact stay, also when their label is the address.

## Which tables are read by the address as before?
- `by_address` in `pg_privacy_address_owners()`: site chats, e-mail conversations of the Workspace, and ERP accounts, which `pg_privacy_person_accounts()` sorts and counts itself. SMS and WhatsApp conversations go by their contact (`conversation-by-number-owner.md`).

## Is it said on a screen?
- No: they are another person's records, neither the person's nor in doubt, as those of the people not ticked at a shared address. ERP accounts and Workspace conversations left out have their sentence.

## How fast is it?
- 100,000 contacts, orders, texts, WhatsApp messages and campaign rows each (MariaDB): finding a person and their records 84 ms before, 53 ms with it; the copy 80 ms before, 143 ms with it; the passive contacts rule 117 to 131 ms a contact before, 117 to 132 ms with it. The queues of messages have no index on the number, so each is read once more. The names of `address-names-counted.md` are in these figures. (confirmed 1, 2026-12-31)

Tests: `tests/privacy_tied_records_test.php`.

Related: docs/memory/core/address-names-counted.md, docs/memory/core/personal-data-request-one-person.md, docs/memory/core/contact-number-since.md, docs/memory/core/shared-phone-number-tick.md
