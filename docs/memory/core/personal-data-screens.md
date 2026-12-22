---
name: personal-data-screens
description: Personal data erasure and export screens (PC4): a kept section's words by inventory category, Export this person's data, only sections with a record listed
---

## What does the erasure's dry run show under a kept section?
- A line in words of what is replaced: the labels of the personal data inventory's categories for the section's table ("Identity, Contact, Address" for shipping addresses), as the Privacy centre's Personal data table names them; never column names. `pg_privacy_erase_section_words()` (`includes/fn/privacy.php`, tested in `tests/privacy_erase_test.php`).
- An entry keyed otherwise than its table (`store_credit`) reads its table's line. A deleted section, or a table the inventory lacks, gets no second line. The same line shows after the erasure.
- Before PC4 the line printed the field list's column names ("name, email, message, contact_id").

## How does the erasure reach the export?
- The side card's quiet button "Export this person's data", under the sentence beside Erase, posts the person the dry run found to `privacy_export.php` with the Erase form's hidden fields (address, user and contact ids, Fediverse account) and the CSRF token; the address never goes into a link.

## Which sections does the export screen list?
- "What the site keeps" lists only the sections holding a record, in the file's order (`pg_privacy_export_screen_sections()`, tested in `tests/privacy_export_test.php`). The others stand under the table in the look's folded sub-row (`pg_sub_fold()`), closed, named by their count ("49 sections hold nothing"); open, it lists their names.
- The downloaded file still writes every section, empty ones too (`personal-data-export.md`). Nobody found: the screen's own notice "The site keeps nothing for this person."
- Before PC4 all 50 sections were listed: the card was over 2,000 px tall for one record and "Download JSON" far down a phone.

## How are the tables drawn?
- Both screens' tables are plain tables straight in a card: `table table-hover mb-0 pg-card-table pg-card-table-fit` in `card-body p-0`, the card `overflow-hidden`, so the cells' fill does not cover the card's round corners at any width (`ui/look-content-screens.md`).
- `pg-card-table-fit` takes off the 40rem a card table keeps under 768 px: two short columns fit a phone. Without it the Records column stood outside the card and was reached only by scrolling sideways (#17732).

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/personal-data-export.md, docs/memory/core/privacy-inventory.md
