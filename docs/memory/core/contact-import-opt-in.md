---
name: contact-import-opt-in
description: The opt-in status on Import Contacts: the switch shown when the file has no Opt In column, a no written to every contact of the address, the consent record, the counts in the result (#17746, #17747)
module: contact_import
---

## Which opt-in status does an imported contact get?
- File with an Opt In column: the cell decides; an empty or unreadable cell is a no (in a row that updates a contact both say nothing, `contact-import-member-update.md`). The switch is not drawn and a posted one is ignored.
- File without one: the switch "These contacts agreed to receive commercial messages", off at first. Off, nobody was asked: the contact is marked (`opt_in_unasked`, `new-contact-keeps-opt-out.md`). The value is always written into the INSERT; before, the column was left out and the database default of 1 made every contact opted in (#17746).
- Either way a new contact whose address has an opted-out contact comes in opted out, and a yes never turns that back.
- Decision: `workflow/decisions-made-product-281.md`; the rule behind it: `opt-in-not-asked.md`.

## How does the form know the file has no such column?
- On choosing a file the page posts it to `import_contacts.php` with `read_headings=1` (a CSV: its first 1 MB; a workbook: whole) and gets JSON `asks_opt_in`. That branch checks the token itself and refuses in JSON.
- `pg_contact_import_headings()` reads the heading row of every sheet; the switch is drawn when any sheet lacks the column, as the sheet is chosen after the upload. The sheet question carries the switch on as a hidden field.
- No answer (network, upload limit): the switch is drawn, since a column in the file counts over it. Another file sets it back to off.

## What does a no in the file change?
- `pg_contact_import_refuse_address()` opts out every contact with that address, also when "Only import contacts with unique email addresses" leaves the row itself out, with audit lines. Before, the others stayed opted in (#17747).
- A contact made earlier by the same import is changed too, but counted as "not opted in", not among the contacts already on file.

## What is written to consent_log?
- One `email`/`marketing`/`granted` row, source `import`, no IP or browser, for each address added opted in by the switch, unless its last answer is a yes already. None for a contact without an address or one kept opted out.
- Nothing for a yes or a no from the column. So a no in a later file leaves an earlier granted row as the last one in the log, as an opt-out by staff does.

## What does the result say?
- How many of the added contacts are opted in and how many not; how many contacts already on file were opted out.

Related: docs/memory/core/import-contacts-hunt.md, docs/memory/core/consent-log-writers.md, docs/memory/platform/iys-client.md
