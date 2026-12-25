---
name: contact-card-tax-exemptions
description: The "Tax exemption" part of Edit Contact (list, Add certificate, End today, Remove), tax_exemptions on the API's customer, and what a deleted contact's certificates do
module: tax_exemption, tax_exemption_card
---

## Where are a contact's certificates written?
- Edit Contact, card "Tax exemption" under "Home and work" (`pg_tax_exemption_card()`, `includes/fn/tax_exemption_card.php`, loaded by `edit_contact.php` alone): shown on a site that sells and has the table, to whoever may open the contact. Create Contact has no such card.
- `tax_exemptions` on the API's customer, under `customers:read` and `customers:write`; the MCP tools take it from the same declaration.
- Both read and write through `includes/fn/tax_exemption.php`; a test refuses a query on the table in the card or the API file.

## How does the card work?
- The dialog stands outside the contact's own form, and `assets/js/pg_contact_tax_exemptions.js` posts `tax_exemption_action` (add, end, remove) to `edit_contact.php` and draws the list again: what was typed in the contact's form stays.
- "End today" makes today the last day, which still counts: the pill stays Valid until midnight and the button goes. "Remove" is for one entered by mistake and asks first, by the rule that what can be added can be removed (`ui/screen-composition-rules.md`).
- While Allow tax-exempt is off the card says that the certificates count once it is on.

- The countries and states of the dialog are read when it is first opened (action "places"), and its Add waits for them; the rows read only the countries they name.
- Measured on a sandbox (2026-12-25), the whole screen: 101 queries with no certificate, 103 with one, 104 with sixty; the card itself takes 1 to 3. With the lists drawn into the page it was 103 and 105, and 11.5 KB more HTML.

## What is refused?
- `pg_tax_exemption_checked()`, one check for the card and the API: a country or a state the shop does not list, a state without its country, no certificate number, a day that is no date. Codes are kept as the shop's list spells them. A past last day is taken, for the record.

## What does the API do with a sent list?
- It replaces the stored one (100 at most); a row that is the same keeps its id, who added it and when. An empty list takes every certificate off; left out, nothing changes. `valid` is an answer only and ignored in a write.
- Every fault is answered in `error.errors` as `tax_exemptions[0].country`. A site whose update has not run answers an empty list, and 503 `service_unavailable` to a write.

## What happens with the contact?
- Every delete of a contact calls `pg_tax_exemptions_contact_deleted()`; a new one must too (`tests/tax_exemption_card_test.php` lists them). An order keeps what it stored of the exemption.
- The undo of an import keeps a contact that has a certificate.
- Each change is one `update` line of the contact in the audit trail, field `tax_exemptions`, which an erasure of the person empties.

Related: docs/memory/commerce/contact-tax-exemptions-table.md, docs/memory/ui/contact-shared-form.md, docs/memory/core/audit-trail-contacts.md
