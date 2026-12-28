---
name: erp-account-postal-address
description: A person's ERP account whose postal address is not its linked contact's: the notice on Edit Account, Fill in this address, the Accounts filter, how the two addresses are compared
module: erp_account_postal
---

## What happens when the linked contact moves house?
- Architect (2026-12-25): nothing changes by itself; the shop is told and changes it. An account keeps its own address, so the next quote, invoice and reconciliation letter were printed with the old one and nothing said so (#20549, PR #20594).
- Only for an account that is a person. A firm keeps its own address (a registered office), on the screen and in the filter.
- Documents already issued keep the address they were printed with.

## What does Edit Account say and do?
- A notice above the form, under the one for the e-mail address, with the contact's address on one line in the order of its country. An account without an address has words of its own.
- **Fill in this address** writes street, city, state, postcode and country into the form's boxes in the browser; other typed fields stay and nothing is saved before Save. The e-mail notice's **Use this address** saves at once.
- The district: a contact has none, so the box is emptied when the city or the postcode becomes another, and stays when both are the same in another writing. In Turkey the contact's city box is the district (`erp_address_from_checkout()`), and it is filled in.
- No button for the read-only accountant, nor for a country the store does not list (the form would refuse it).
- An address over 255 characters is filled in and refused on Save by the form's own rule (`erp-account-whole-address.md`).

## How are the two addresses compared?
- `pg_erp_postal_offered()` (`includes/fn/erp_account_postal.php`, pure) is the one answer. The contact is read as when an account is opened from it: two lines joined, city and state by the country, the store's country where a side names none, and the home address for a person without a business one (`erp-account-whole-address.md`).
- Left out: letter case, spaces, punctuation, İ/I/ı, ß and ss, the Greek accent and final sigma, digits of another script. Two numbers keep a gap (10/5 is not 105). ü and u differ, and so do ü and ue.
- A country is one by its code or its name; a state by the store's states list, code or either name ("CA", "California"; "東京都", "Tokyo"). A state one side lacks is a difference. The district is not compared.
- A contact without a street offers nothing, also when it has a city: taking that over would empty the account's street.

## How does the Accounts filter find them?
- Show › "Postal address is not the contact's" (`filter=postal`). The comparison cannot be said in SQL, so `pg_erp_account_postal_ids()` walks the linked accounts of people, 2,000 at a time, on each opening of the screen (the count) and on each batch while the filter is on; the export follows it.
- Edit Account reads its one account with the same query and function, so both answer the same; a test holds them together.
- Cost: 20,000 people's accounts, 0.16 s and 13 queries, about 5 MB. Plain ASCII takes a short way in `pg_erp_postal_fold()`; without it 0.58 s.

## Where is it not said?
- The invoice, quote and reconciliation screens, the overdue digest and the API (`contact_email` has no postal twin).

Tests: `tests/erp_account_postal_test.php`.

Related: docs/memory/erp/erp-account-contact-address.md, docs/memory/erp/erp-account-whole-address.md, docs/memory/erp/erp-paged-account-list.md
