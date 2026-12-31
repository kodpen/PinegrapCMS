---
name: erp-account-contact-link-writers
description: How the account's contact_id and the contact's erp_account_id are written: one transaction, the contact's row held, a new account saved with its link, updates by id against deadlocks.
---

## Which functions write the link between an account and a contact?
- `erp_account_link_contact()` for a chosen contact, `erp_account_for_contact()` for an account opened from an order, `erp_account_save_linked()` for a new account of Create Account or the API's `POST /erp/accounts`; all in `includes/erp/accounts.php`.
- `contacts.erp_account_id` is written only by their `erp_account_card_write()` and by a contact merge.

## What does a writer keep to?
- Both sides are written in one transaction, or neither: a refused or failed link leaves no new account behind, and the form and the API answer on `contact_id` with the reason.
- `erp_account_contact_lock()` first: the contact's row is held and its card read again, so two requests at one moment open one account and the second takes it. The contact is locked before the account, everywhere.
- The question to GİB is asked before the row is held: no lock waits for another server.
- A failure rolls the caller's transaction back too, whatever the depth (`erp_tx_rollback()`): a caller that goes on afterwards writes outside its transaction.

## Why are the contacts of an account let go by their ids?
- An `UPDATE contacts … WHERE erp_account_id = N` locks the place in the index where the next account's number goes. Four processes opening 60 accounts each with it: 19 of 240 calls ended in a deadlock; by ids read first, 0 of 480 (measured 2026-12-31). For the same reason nothing asks `FOR UPDATE` on `erp_accounts.contact_id`.

Tests: `tests/erp_account_card_write_test.php`.

Related: docs/memory/erp/erp-account-contact-link.md, docs/memory/erp/erp-account-save-partial-writes.md
