---
name: import-zero-dates
description: A date cell of zeros only (0, 0000-00-00 00:00:00, 00/00/0000) in an imported file means no date: which importers read it so, what is still refused
module: forms
---

## What does a date of zeros mean in an imported file?
- No date, as an empty cell: other systems write `0`, `0000-00-00 00:00:00` or `00/00/0000` where they have none. Import Key Codes takes it as a code that does not expire; no word is said and the row is kept.
- Before, only an empty cell and exactly `0000-00-00` were read so: a key code's row with `0` was left out as "is not an expiration date" (#21240).
- One rule: `pg_date_input_zero($text)` (`includes/fn/forms.php`): only zeros, or zeros with `- / . ,` between, a midnight after them allowed (`00:00`, or dotted `00.00` / `00.00.00` as some countries write a time, only behind the zeros: `00.00` alone is no date of zeros); also a lone `00:00` or `00:00:00`, which is how a workbook's date cell holding 0 reaches the importers.
- Ask it only of a cell known to be a date: in another column 0 is a number (a serial date, an amount, a count).

## Which importers read it so?
- Import Contacts and Import Users (Expiration Date): no end. Before, their own pattern refused `00:00:00`, commas and spaces round the marks, and a member's row with one was left out; it let malformed times through (`0000-00-00 0`), which are named now.
- Import Key Codes; Import Submitted Forms (date, date and time; in a time field 00:00 stays midnight); the record import that updates existing records (a zeros cell clears a stored date only where an empty cell does).
- A Data table's date column. The type guess of a new column is unchanged: 0 counts as a number there.
- Webflow and Wix collections (field and publishing day), and WooCommerce's `Date sale price ends`: a zero day had ended the sale. A collection's date field stored `-0001-11-30` for zeros with a dotted midnight.

## What is still refused or read otherwise?
- Text that is no date (`soon`), a two-digit year, zeros with a time other than midnight or a malformed one: named in the import's problem list as before. Key codes also refuse a date with a time.
- Import Short Links names a zero expiry as a line error: its file is Pinegrap's own format. The ERP bank import needs a date in every row. WordPress and Trello have their own empty date.

Tests: `tests/import_zero_dates_test.php`, `tests/contact_import_member_end_test.php`; the readers' differences in `tests/import_cell_test.php`.

Related: docs/memory/core/contact-import-cells.md, docs/memory/commerce/key-code-import.md
