---
name: erp-account-whole-address
description: The Address of an ERP account holds both address lines of the contact or the order; over 255 characters the account is not opened and the shop is told, so its invoice and e-document lose nothing
---

## Which address does an ERP account take?
- Address 1 and Address 2 joined with a space, from the contact's business address (`erp_account_data_from_contact()`) as from an order's billing block (`erp_account_data_with_order()`). Before (#18674) the contact's Address 2, with the floor and the door number, was missing from the account, its invoice and the e-document.
- An account opened before keeps its address: nothing is rewritten.

## What happens when the two are over 255 characters?
- `erp_accounts.address` and `erp_invoices.account_address` are `varchar(255)`, the lines up to 511 together. The rule is the carriers' (`commerce/address-text-lengths.md`): the whole address or the shop is told, never a cut one (#18645).
- `erp_account_save()` refuses a longer address and names the account, so every writer is covered; the invoice copies the account and cannot be longer.
- What the shop is told: the account form marks Address; an order's invoice (screen, API, automatic invoice's bell) gives the reason `account_address_long`, which names nobody as the bell goes to phones; **Open accounts** on ERP > Accounts names up to ten contacts. The way out is the same: open the account from the contact, with a shorter address.
- A field the operator may not read (no contacts right) is left out on save as a whole address, with a warning on the next screen (`erp_account_data_filled_from_contact()`).
- `erp_account_for_contact()` answers 0 for this as for a contact that is gone; its last, by-reference argument holds the name when the address was the reason. A new caller reads it before it says the contact is missing.

## Why is the rest of the address not put in a note?
- An invoice's notes outlive the erasing of a person's data, and one provider does not send them. A wider column is not needed: a real address fits 255.

Tests: `tests/erp_account_whole_address_test.php`. Related: docs/memory/erp/erp-account-contact-link.md, docs/memory/erp/erp-notice-texts.md
