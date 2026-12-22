---
name: erp-account-overview
description: Start file of the ERP account card notes: the card's rules by country, its link to a contact, saving part of a card, the accounts CSV out and in, prices and currency, which note holds what
---

## What is an ERP account?
- A customer, a supplier or both in the accounting module, kept in `erp_accounts` and edited on its account card. Its balance is written by its documents only: no form and no import changes it.

## Which note holds what?
- The link to a contact and a user, and opening accounts from contacts or orders: `erp-account-contact-link.md`.
- Tax number check and width, the tax id's label and the Turkish-only parts by the account's country: `erp-account-country-rules.md`; the check against VIES: `erp-account-vat-check.md`.
- What a partial update may leave out: `erp-account-save-partial-writes.md`.
- Import accounts and Accounts (CSV): the steps and the export profiles in `erp-account-csv-import-export.md`, how a file is read and matched in `erp-account-csv-import-reading.md`, an exported file edited in a spreadsheet in `erp-account-csv-reimport.md`.
- Prices of one account: `erp-account-prices.md`; an account in another currency: `erp-account-fc-position-side.md`.
- The Lead time field of a supplier: `erp-account-lead-days.md`.

## How is a new part added?
- A new column of the card is saved in `erp_account_save()` with the rule of `erp-account-save-partial-writes.md`, and gets a heading in the export and in `erp_import_field_synonyms()`. Its note joins this list.
