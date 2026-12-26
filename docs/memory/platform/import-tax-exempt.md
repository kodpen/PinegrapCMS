---
name: import-tax-exempt
description: Shopify's customers file, column Tax Exempt: nobody is made exempt, the import's report names the customers (card "Tax exempt in the old shop"), by contact id, with a CSV of all of them
module: importers
---

## What happens to the column Tax Exempt?
- No exemption is written: the customers whose row says yes are named in the report, as an exemption needs a certificate the file does not carry (`commerce/contact-tax-exemptions-table.md`).
- Symptom before: the column was dropped without a word, so resellers and schools were charged tax on their first order here and nobody knew.
- The cell is read by `pg_opt_in_answer($cell, true)`: yes, true, 1 in any case, and what a spreadsheet saves TRUE as in another language (DOĞRU, WAHR). Anything else is no.

## What does the screen say?
- Import from another platform, a finished import: the card "Tax exempt in the old shop" with the number (the ones deleted since and the rows without a contact in it, each said on a line of its own), the first 50 with a link to the contact, "and N more" and "Download the customers (CSV)" (`import.php?id=…&export=tax-exempt`, all of them, a line in the Site Log).
- Before the start: the number under "What the file holds" and "Tax exempt" beside the item.
- One sentence (`pg_import_tax_exempt_sentence()`): no exemption is taken over, and staff switch on Tax-Exempt in Add Local Order. The step that puts certificates on the contact card (TE2 of `plans/tax-exemption-certificates.md`) rewrites it.

## Why ids and not names?
- `report.tax_exempt` holds contact ids; the names are read when the report is opened (`pg_import_tax_exempt_contacts()`). So an erasure or a deletion reaches them by itself; one gone is only counted.
- One merged away is followed to the contact that stayed, by the audit trail's `merge` line.

## Who is named?
- The contact made, one on file already (skipped by address) or the one an earlier import made of the row, each once. So the same file again, and an import cut off and gone on with, name the same people.
- A row known by its line alone (no id, no address) counts as an earlier import's only when the name is the same.
- Named by name, else company, e-mail, mobile number. A row that made no contact (a company alone) is counted, and its line under "Notes, skipped and failed" says it was marked.
- After Undo only contacts that stayed are named.

## Which other files carry such a mark?
- None that is read: Squarespace's customers file has no such column; no page lists the headings of Wix's contacts file, and its plan step has no row for it; WooCommerce, WordPress and Webflow bring no customers.
- Import Contacts does not know a Shopify file as one: it names the heading "Tax Exempt" among the columns it did not use, and no customers.

Tests: `tests/import_tax_exempt_test.php` (SQLite, on the tables of `tests/helpers/import_sms_consent_run.php`).

Related: docs/memory/platform/import-shopify.md, docs/memory/platform/import-framework.md, docs/memory/commerce/counter-sale-tax-exempt.md
