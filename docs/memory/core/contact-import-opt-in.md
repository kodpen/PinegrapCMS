---
name: contact-import-opt-in
description: Opt In in a contact or user import: which cell is a yes, a no or no answer, the switch of a file without the column, a clear no written to every contact of the address, the counts
module: contact_import
---

## Which opt-in status does an imported contact get?
- File with an Opt In column: the cell decides. The switch is not drawn and a posted one is ignored.
- An empty cell, or a word that is neither yes nor no, says nothing in every import mode: the new contact comes in opted out and marked (`opt_in_unasked`), contacts on file are not touched, and an unknown word is named in the result.
- Architect (2026-12-24): nobody asked must not take a consent away; it corrects "an empty cell is no" of 22 December. Before, one empty cell opted out every contact of the address.
- File without the column: the switch "These contacts agreed to receive commercial messages", off at first. Off, nobody was asked: the contact is marked (`opt_in_unasked`, `new-contact-keeps-opt-out.md`). The value is always written into the INSERT; before, the column was left out and the database default of 1 made every contact opted in (#17746).
- Either way a new contact whose address refused comes in opted out, also when the refusal's contact is gone (`refusal-outlives-contact.md`).
- Decision on the switch: `workflow/decisions-made-product-281.md`; the rule behind it: `opt-in-not-asked.md`.

## Which words are a yes, and which a no?
- `pg_opt_in_words()` (`includes/fn/software_languages.php`): one list for all languages, whatever the panel speaks, over `pg_yes_no_words()`. `pg_opt_in_answer()` reads a cell with it: true, false or null.
- A word joins it only when it means the same in all of them and is an answer: "Never subscribed", "pending", "bounced", "cleaned" and "active" are none.
- Left out on purpose: a lone `o` (French oui, but also a typed zero) and a dash (an empty cell in many files).

## Were people opted out by an empty cell before given back?
- No. The audit line of such a change does not say whether the cell was empty or a no, and opting somebody in on a guess is the worse fault. A shop that knows its file can switch them on by hand.

## How does the form know the file has no such column?
- On choosing a file the page posts it to `import_contacts.php` with `read_headings=1` (a CSV: its first 1 MB; a workbook: whole) and gets JSON `asks_opt_in`. That branch checks the token itself and refuses in JSON.
- `pg_contact_import_headings()` reads the heading row of every sheet; the switch is drawn when any sheet lacks the column, as the sheet is chosen after the upload. The sheet question carries the switch on as a hidden field.
- No answer (network, upload limit): the switch is drawn, since a column in the file counts over it. Another file sets it back to off.

## What does a clear no in the file change?
- `pg_contact_import_refuse_address()` opts out every contact with that address, also when "Only import contacts with unique email addresses" leaves the row itself out, with audit lines. Before, the others stayed opted in (#17747). A yes never undoes it.
- A contact made earlier by the same import is changed too, but counted as "not opted in", not among the contacts already on file.

## What is written to consent_log?
- One `email`/`marketing`/`granted` row, source `import`, no IP or browser, for each address added opted in by the switch, unless its last answer is a yes already. None for a contact without an address or one kept opted out.
- Nothing for a yes or a no from the column. So a no in a later file leaves an earlier granted row as the last one in the log, as an opt-out by staff does.

## What does the result say?
- How many of the added contacts are opted in and how many not; how many contacts already on file were opted out; how many rows had an Opt In cell that said nothing.

Related: docs/memory/core/contact-import-consent-headings.md, docs/memory/core/import-contacts-hunt.md, docs/memory/core/consent-log-writers.md, docs/memory/platform/iys-client.md
