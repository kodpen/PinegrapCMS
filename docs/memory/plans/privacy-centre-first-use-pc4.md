---
name: privacy-centre-first-use-pc4
description: Step PC4 of privacy-centre-first-use: the dry run and the sections table of Contacts › Personal data erasure and export, the export's button; poll 28 on a person with an open request
---

## What was seen? (2026-12-02, 1440 and 375 px, a person with one contact and one open request)
- Erasure (`privacy_erase.php`, about 116): the dry run prints column names under a kept section's label: "name, email, message, answer, contact_id, user_id" (the keys of the entry's `fields`).
- Erasure: "Export the person's data first if they asked for a copy" is a sentence: the export is not linked and asks for the address again.
- Export (`privacy_export.php`, about 130): "What the site keeps" lists all 50 sections, 49 of them with 0: the card is 2,147 px tall for one record. On a phone the side card comes after it, so "Download JSON" is 2,914 px down the page.
- Both: the table lies flush in its card (`card-body p-0`, the card's overflow visible): its square corners cover the card's rounded foot.
- The dry run says nothing of the person's open request. The erasure replaces its name and address and leaves it open: `pg_privacy_request_send()` then mails a token and answers `mail`, so the request can be neither answered nor refused; its days go on and `pg_privacy_requests_remind()` reminds staff at 7 and 2 days.

## PC4 (S): what is built?
- `privacy_erase.php`, `privacy_export.php` and a helper in `includes/fn/privacy.php`; the engine (`pg_privacy_erase()`, its field list) and the file's format (every section written, `core/personal-data-export.md`) do not change.
- Erasure: under a kept section's label the line says in words what is replaced: the labels of the inventory's categories for that table (`pg_privacy_inventory()`, `pg_privacy_inventory_categories()`), as the Privacy centre's Personal data table names them: for a request "Identity, Contact, Messages and notes". A section the inventory lacks gets no second line. The same line shows after the erasure.
- Erasure: the side card gains a quiet button "Export this person's data": it posts the person the dry run found to `privacy_export.php` (the hidden fields the Erase form already carries), never the address in a link. The sentence under Erase keeps its other two points.
- Export: the table lists the sections that hold a record; the others stand under it in the look's fold, closed, its summary their count ("49 sections hold nothing"). With no record at all the screen's own notice stays.
- Both tables are the look's table in a card (Design examples): the corners stay round at every width.
- Tests: `tests/privacy_erase_test.php` (a section's words), `tests/privacy_export_test.php` (which sections are listed); both pure. Opened on a sandbox at 1440 and 375 px: a person with an order and a request, the export, the dry run, then the erasure.
- Memory: `core/personal-data-erasure.md`, `core/personal-data-export.md` (what each screen shows).

## What waits for the owner?
- Poll 28 (2026-12-02, message 392): what happens when the person to erase has an open privacy request: the erasure is refused until the request is answered (recommended; an erasure request is then done from its Answer tab, "Erase and send"), the erasure closes the request as erased, or as today. PC4 does not wait; the answer becomes a step after it, written into this file.

## Which order?
- PC4 starts after PC3 has landed: both change `privacy_export.php`. It shares no file with PC1 and PC2.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/personal-data-export.md, docs/memory/core/privacy-requests.md, docs/memory/plans/privacy-centre-first-use.md
