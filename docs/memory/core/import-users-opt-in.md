---
name: import-users-opt-in
description: The opt-in status of the contact Import Users makes: the rule, switch, consent record and result of Import Contacts, from the same functions; the contact's audit line (#17935)
module: contact_import
---

## Which opt-in status does the contact of an imported user get?
- The one Import Contacts gives (`contact-import-opt-in.md`): with an Opt In column the cell decides, and an empty or unknown one asked nobody: the new contact is marked and contacts on file stay as they are; without one the switch "These contacts agreed to receive commercial messages" does, off each time a file is chosen, also after a refused file.
- The status stands on the contact made with the user; `user` has no opt-in column, so the two cannot part.
- Before, `opt_in` was left out of the contact's INSERT for a file without the column, and the database default of 1 opted everybody in (#17935).

## Whose status can the import change besides the new contact's?
- Users on file: none, a file naming their address is refused whole.
- Contacts on file with the address: only a no in the column, which opts all of them out. A row skipped because an earlier row took its address or user name still counts for its no.
- A yes, or the switch, never turns an earlier refusal back: the new contact comes in opted out and the result says so (`refusal-outlives-contact.md`).

## What do both screens share?
- `includes/fn/contact_import.php`: `pg_contact_import_opt_in_switch()`, `pg_contact_import_opt_in_script()` (asks the screen itself with `read_headings=1`), `pg_contact_import_answer_headings()` (the JSON answer), `pg_contact_import_row_opt_in()` over `pg_contact_import_opt_in()` (the rule), `pg_contact_import_refuse_address()`, `pg_contact_import_consent()`, `pg_contact_import_opt_in_result()` (the result's sentences).
- Each screen keeps its own `convert_column_name()`: Import Users knows no Turkish headings but those of the consent column (`contact-import-consent-headings.md`).

## Where is it recorded who turned the switch on?
- `consent_log` has no column for the member of staff: the row says source `import`, the new contact and the imported user.
- The contact's `create` line in the audit trail, with its opt-in status, names who ran the import. Import Users wrote none before.

Related: docs/memory/core/contact-import-opt-in.md, docs/memory/core/import-users-hunt.md, docs/memory/core/audit-trail-contacts.md
