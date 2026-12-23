---
name: connected-records-card
description: The "Connected records" card of Edit Contact and Edit User: pg_person_records_card_html(), the ledger line, a name without a link for a record that cannot be opened (direct_names)
module: person_records
---

## What is the card?
- `pg_person_records_card_html($records, $options)` in `includes/fn/person_records.php` (PN2 of the plan `features-merged-2`). Edit Contact draws the contact's users with it, Edit User the user's contact. Header: the title and "Open contact"; under the rows the ledger line, one account a line (in the header two of them wrapped under the title); a row is `pg-contact-card`: picture or a person icon, the name, the kind, and for a contact the e-mail and member number.
- It replaced the card "Connected Account of this Contact", the card "Contact" and the ledger button in Edit Contact's toolbar. The screens read the ties once, with `pg_person_records()`, and write no query of their own.
- Options: `class` (the margin of the screen's other cards), `missing` (what stands there when no record is tied: "Create a user for this contact" or "Create Contact"), `send_to` (where Edit Contact returns to), `open_account` (`pg_person_may_open_account()`).

## What does somebody see who may not open the record?
- Its name as plain text, no link, no e-mail. Architect's rule: a merging step changes nothing anybody sees beyond what the step says, and a name is not hidden.
- Both screens add `'direct_names' => true` to the viewer: a contact's users and a user's contact are then `known` with a name, `id` 0 and an empty `url`. A record further away (another user of the same contact, a current account) stays its kind only. The Workspace never sets it.

## What does the ledger line show?
- `pg_person_ledger_html()`: every current account of the contact, active first, with the balance and "owes you" / "you owe"; "Open an Account" when there is none, except for the ERP's read-only right. Without the ERP right nothing is drawn, and nothing tells that an account exists.
- Until PN2 each screen showed the account with the lowest id alone, an inactive one too, and one user of a contact that has several.

## Which name does Edit User give the contact?
- The one in the head of the screen (first and last name, else the username), put over the row's name, so a contact with a company only is called as before.

## What does the ERP side still need?
- Edit Account and the ERP drawer draw their own contact card (`erp_contact_summary()`); the card above starts from a contact or a user and does not draw an account's card yet.

Tests: `tests/person_records_test.php`. Related: docs/memory/core/person-records-read.md, docs/memory/ui/contact-picture-places.md
