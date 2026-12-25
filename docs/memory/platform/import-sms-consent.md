---
name: import-sms-consent
description: The answer to marketing SMS in a shop's customers file (Shopify, Wix; #20297): the consent_log row, for which number, a no given here, a second upload, the report
module: importers
---

## Which files carry the answer?
- Shopify's customers file ("Accepts SMS Marketing") and Wix's contacts file (its SMS subscription status, a row "SMS subscription status" of the plan step, `pg_import_wix_contact_guess()`). Squarespace's customers file has no such column; WooCommerce, WordPress and Webflow bring no customers.
- Symptom before (#20297): the column was dropped without a word, so an SMS campaign left out every customer who had agreed in the old shop.

## What is written?
- `pg_import_contact_sms_record()` (`includes/import/write_contact.php`): one `consent_log` row, channel `sms`, purpose `marketing`, source `import`, no IP: `granted` for a yes, `refused` for a no. No column of `contacts` holds it (`core/sms-consent-box.md`).
- The cell is read by `pg_opt_in_answer()`, as Import Contacts reads its own: every language it knows. An empty cell, "Never subscribed", "pending", an unknown word or a file without the column writes nothing.

## For which number?
- The one the contact is saved with (`contacts.mobile_phone`: Shopify's `Phone`, not the address's phone). Shopify's leading apostrophe before a number is dropped.
- A yes needs a number `pg_sms_number()` reads with the contact's country, else the site's: the reading a campaign asks with (`sms-number-country.md`). A no is kept for any number written.
- No such number: no row, and the contact is counted.

## What does the report say?
- One sentence with how many answers were not kept, a yes and a no apart. A writer counts through `counted` in its answer (`pg_import_report_count()`, `pg_import_report_counted()`), as thousands of rows would each take a line of the report. Shopify writes "no" for every customer who was never asked, with or without a phone.
- Answers taken are not named, as the e-mail ones are not.

## Which is stronger, a no given here or the file's yes?
- The no. A contact on file is skipped and its row's yes changes nothing. A person who refused SMS and is written again as a new contact gets no yes (found by the address, after an erasure by the number too), and the report counts them; a no another file gave gives way to this file's yes once its contact is gone (`core/refusal-outlives-contact.md`). A no of another contact with the number stops the campaign by itself (`sms-marketing-kind.md`).

## What does a skipped row's no do?
- It writes a `refused` row for every contact of the address, and for the contact an earlier import made of the same row while it still has the row's number (a contact without an address). The report says so when somebody had said yes.
- Once: with a `refused` / `import` row of the person, the same file uploaded again takes nobody off who agreed since.
- A no in a row without a number says nothing.

## What does Undo do?
- The contact goes, its consent rows stay, the e-mail and the SMS one alike.

Tests: `tests/import_sms_consent_test.php` (SQLite; asks `pg_sms_marketing_permission()` for sites in three countries).

Related: docs/memory/platform/import-shopify.md, docs/memory/platform/import-wix.md, docs/memory/platform/import-skipped-rows.md, docs/memory/platform/sms-campaigns.md
