---
name: import-skipped-rows
description: Content import: when an item counts as imported before (another shop's handle, deleted since, 30 days on) and what a skipped row still does: its no to marketing e-mail and SMS, the old address
module: importers
---

## When does an item count as imported before?
- `pg_import_seen()` (`includes/fn/importers.php`), asked by the run and the dry run: its source key stands in `import_items` of this import or an earlier one of the kind that is not undone.
- A product another import made also has to have the item's SKU (or one of its variations') or start with its title (`pg_import_product_differs()`, pure). A shop's CSV names no shop, so two shops with a product at the handle `classic-tee` share the key; the second shop's product was skipped as "Imported already".
- An item whose row is gone is still skipped, with "Imported already, and deleted on this site since.": it is not brought back, as somebody may have deleted it on purpose. Before, the report said only "Imported already". Undo the import first to have it made again; products too, though Undo sends them to the Recycle Bin (`import-undone-products.md`).
- A product that lies in the Recycle Bin says so: "Imported already; it is in the Recycle Bin."

## What stays in import_items after 30 days?
- The rows of records, pages, files and comments: their key is the only thing that tells them apart. Contact, product, redirect and author rows go (`pg_import_swept_kinds()`): their writers look on the site itself (address, SKU, name), and a contact's key holds an address.
- So an article of a later upload finds no account of its author and has no owner (#24216): the report says once how many, and that Edit Submitted Form gives one by hand ("Give this record to an account"). Counted by `pg_import_record_ownerless()` for every article that names an author. Keeping the author rows longer is the owner's question (personal data, Privacy centre `import_keys`).
- Symptom before: the same WordPress export uploaded 31 days later made every article and comment a second time.
- Undo closes by the import's end time, so the kept rows open nothing.

## What does a skipped contact still do?
- A no in its row (`opt_out`: Shopify's "no", Wix's "Unsubscribed") opts out every contact of the address (`pg_import_skipped_contact()`), as Import Contacts does (`core/contact-import-opt-in.md`), and the report says so. Also for a contact an earlier import made. Symptom before: a customer of both firms who had left the other firm's list went on getting campaigns.
- A no to marketing SMS stops the SMS of those contacts in the same way, once: `import-sms-consent.md`.
- An empty cell, "Never subscribed" and "Pending" are no answer and change nothing.
- Once an address: with a `refused` / `import` line in `consent_log` the same no is not news, so uploading the file again takes nobody off who subscribed since.
- A yes, tags and other cells of a skipped row change nothing. Undo gives no permission back.

## What does a skipped product say?
- Its addresses on the old site that nothing answers here: "Its old address leads nowhere here: /products/mug" (`pg_import_skipped_product()`). No redirect is guessed to the product that holds the SKU: two firms use one code for different things.

Tests: `tests/import_between_test.php`, on `tests/helpers/import_between_run.php` (SQLite).

Related: docs/memory/platform/import-framework.md, docs/memory/platform/import-redirects.md, docs/memory/platform/import-shopify.md
