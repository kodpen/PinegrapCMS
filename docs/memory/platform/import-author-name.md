---
name: import-author-name
description: Content import: how an author's name of the old site stays on the articles - a contact without an address behind the disabled account, which name it takes, deletion and undo
module: importers
---

## Where does an imported article's byline come from?
- From the record's contact (`forms.contact_id`), as every byline does: an account has a username alone, which is never shown (`designer/submitted-form-system-fields.md`).
- `pg_import_user_contact()` (`includes/import/write_user.php`) makes the contact, the account points at it, and `pg_import_write_record()` writes it on each article of the author.
- Before (2027-01-01) the name was dropped: Author Name was empty on designed pages and the structured data named the site, against the owner's "the byline is kept" (`workflow/decisions-made-product-19.md`).

## Which name?
- The display name, which the old site showed: as first and last name when they make it up, else whole as the nickname (a pen name keeps the real one off the page here too).
- A display name that is the login or holds an @ is not taken: then the first and last name, or none and no contact.

## Why has the contact no e-mail address?
- The export proves the address to nobody, and contacts are found by it. It stands on the account; the erasure and the export of personal data reach the contact through the account. Not subscribed, marked as not asked.

## What happens when an author goes?
- Account deleted: the contact and the byline stay. Erased: the articles go with the person, as any member's submissions.
- Undo removes the contact with the account; a taken-over account keeps it.
- Two accounts of one author are not merged: contacts pair by address or phone. An article is given to another by "Give this record to an account".
- Authors left out: the articles name no author, which the row now says (before: "Authors are kept as names").

Tests: `tests/imported_shop_following_months_test.php`.

Related: docs/memory/platform/import-records.md, docs/memory/platform/import-wordpress.md
