---
name: connected-records-card
description: The "Connected records" card of Edit Contact, Edit User, the ERP account form and drawer: its functions, the ledger line, a name without a link for a record that cannot be opened (direct_names)
module: person_records
---

## What is the card?
- `pg_person_records_card_html($records, $options)` in `includes/fn/person_records.php` (PN2 of the plan `features-merged-2`). Edit Contact draws the contact's users with it, Edit User the user's contact.
- Header: the title and "Open contact"; under the rows the ledger line, one account a line (in the header two of them wrapped under the title); a row is `pg-contact-card` (`pg_person_rows_html()`), the frame `pg_person_card_shell_html()`: picture or a person icon, the name, the kind, and for a contact the e-mail and member number.
- It replaced the card "Connected Account of this Contact", the card "Contact" and the ledger button in Edit Contact's toolbar. The screens read the ties once, with `pg_person_records()`, and write no query of their own.
- Options: `class` (the margin of the screen's other cards), `missing` (what stands there when no record is tied: "Create a user for this contact" or "Create Contact"), `below` (HTML under the record, `user-own-contact.md`), `send_to` (where Edit Contact returns to), `open_account` (`pg_person_may_open_account()`).

## What does somebody see who may not open the record?
- Its name as plain text, no link, no e-mail. Architect's rule: a merging step changes nothing anybody sees beyond what the step says, and a name is not hidden.
- Both screens add `'direct_names' => true` to the viewer: a contact's users and a user's contact are then `known` with a name, `id` 0 and an empty `url`. A record further away (another user of the same contact, a current account) stays its kind only. The Workspace never sets it.

## What does the ledger line show?
- `pg_person_ledger_html()`: every current account of the contact, active first, with the balance and "owes you" / "you owe"; "Open an Account" when there is none, except for the ERP's read-only right. Without the ERP right nothing is drawn, and nothing tells that an account exists.
- With several accounts, or beside the open one on an ERP screen, each line reads the account's title ("Engine Ltd: …"); one alone reads "Ledger account: …". A long title wraps (`h-auto`, as a `pg-button` has a fixed height). A passive account has the "Passive" badge. Before #22613 every line read "Ledger account: <balance>", so nothing told them apart and another account's balance on Edit Account read as the open one's.
- The balance is in the base currency, also for an account kept in another one; the account's own screen shows both.
- Until PN2 each screen showed the account with the lowest id alone, an inactive one too, and one user of a contact that has several.

## Which name does Edit User give the contact?
- The one in the head of the screen (first and last name, else the username), put over the row's name, so a contact with a company only is called as before.

## How does the ERP draw it?
- `erp_connected_records($account_id, $contact_id, $user)` reads and `erp_connected_records_html()` draws (`includes/erp/connected_records.php`): the contact with company, phone, place and orders, its users, its other current accounts (never the open one; the rows are read from the account when it is saved with the contact). Edit Account and Create Account put it beside the contact search and Unlink, the drawer in a section of its own.
- The contact is the one the form carries; not saved yet, it says "Linked when the account is saved." How much is read: `ui/erp-contact-search-rights.md`.
- The order count is a button for who may open the contact, else a line of text.

Tests: `tests/person_records_test.php`, `tests/erp_connected_records_test.php`. Related: docs/memory/core/person-records-read.md, docs/memory/ui/contact-picture-places.md
