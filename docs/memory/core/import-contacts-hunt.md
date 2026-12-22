---
name: import-contacts-hunt
description: Bug hunt of Import Contacts (2026-12-22, #17739): double sending, opt-out lost on an exported or spaced address, backslash cells, rates, empty rows, headings-only file; what read clean, what is open
module: contact_import
---

## Which area was hunted?
- `import_contacts.php` and `includes/fn/contact_import.php`, on a sandbox: the form at 1440 and 390 px in light and dark, the result with warnings, files of every kind below, an administrator and a user with limited contact groups. Import Users: `import-users-hunt.md`.

## What did the hunt fix?
- A second press of "Import Contacts" while the first ran imported every row twice: the form is sent once and says "Importing…" (`ui/send-once-screens.md`).
- The opt-out look-up read the cell before its export guard and spaces were removed, so a contact who had opted out came in opted in. The address is now read once, first; the result says how many contacts were kept opted out.
- A cell ending in a backslash swallowed the next cells (`csv-escape-argument.md`).
- A commission rate outside 0 to 100 was stored; now left empty and named.
- A total line, a note or a row whose only value was a refused address or a yes/no made an empty contact: `pg_contact_import_row_empty()` leaves it out, named by line.
- A file with only headings or blank rows answered a green "0 contacts were imported"; now refused with the reason.
- Line numbers were short by the line breaks inside the headings, and a heading with a line break was not recognised.
- A long address in the warning pushed a phone's screen sideways: the list has `text-break`.

## What read clean?
- Export and import again: names, notes with quotes and line breaks, `=`/`-`/`+` cells, dates and opt-in come back the same (CSV and .xlsx).
- Limited user: only the own contact groups are offered and written, a foreign group or none is refused. Groups filled by rules are neither offered nor written.
- Comma, semicolon and tab files, BOM, Windows-1254, unique mode, unreadable dates; 12,000 rows in about 15 seconds.

## What was left as it is?
- An export brought back warns that `mail_status` is not a known heading: true, the bounce state is not imported.

## What is open?
- A file without an Opt In column makes contacts opted in (the column's default). Decision parts 136 and 239 leave import out: issue #17746.
- A row that says no does not opt out the other contacts with the same address, which the contact form and the API do: issue #17747.

Related: docs/memory/core/contact-import-cells.md, docs/memory/core/csv-import-feedback.md, docs/memory/core/contact-import-group-joins.md
