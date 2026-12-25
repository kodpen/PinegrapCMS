---
name: erp-account-contact-address
description: An ERP account whose e-mail address is not its linked contact's: the notice with Use this address, the Accounts filter, the overdue digest, the API's contact_email
module: erp_account_address
---

## What happens when the linked contact's e-mail address changes?
- Architect (2026-12-24): nothing changes by itself; the shop is told and changes it with one press. An account keeps its own address, so invoices, letters and reminders went on to the old one and nothing said so.
- `pg_erp_address_offered($account_email, $contact_email)` (`includes/fn/erp_account_address.php`, pure) is the one answer to "does it differ, and to what". Letter case, outer spaces and the two spellings of a domain (例え.jp / xn--) do not count. An empty, erased (a token) or invalid contact address offers nothing, and so does a deleted contact.
- An account without an address counts as differing: a hand send starts with the Invoice e-mail address or an empty box and the reminder passes it over. It has its own words, the same button.

## Where is it said?
- Edit Account, above the form; the E-mail to the customer card of an issued invoice (`edit_erp_invoice.php`); the Send by e-mail card of the Reconciliation Letter (`erp_reconciliation.php`), the only statement sent by hand. No screen sends a payment reminder by hand: Aging and the Overdue reminders card have no send, so no notice.
- Quotes and purchase orders are e-mailed to the account's address too and do not say it.

## What does "Use this address" do?
- `pg_erp_account_address_use()` writes `erp_accounts.email` and `updated_at` alone, with the line an edit leaves ("erp account (…) was changed"). `invoice_email` is never touched.
- The right is the one to edit an account (`pg_erp_account_address_may_use()`: the ERP right without the read-only one). The read-only accountant sees the notice on Edit Account without the button; the send forms are not drawn for them.
- The button posts the address it shows. A contact changed in the meantime is refused, not taken over unseen.
- On the invoice it is a button of the e-mail form, so the subject and message typed stay; in the recipient the old address gives way to the new one and others stay (`pg_erp_address_followed()`). An unseen submit button before it keeps Enter on Send the e-mail.
- With an Invoice e-mail address on the account the invoice goes there: the notice then speaks of the reminders and letters, and the recipient stays.

## How does the Accounts filter find them?
- Show › "E-mail address is not the contact's" (`filter=address`): `pg_erp_account_addresses()` reads the differing pairs in one query, compared as bytes since the collation takes é for e, and the PHP function decides. The Excel export follows the filter.

## How is an account named once in the overdue digest?
- The digest's e-mail names the accounts behind its documents, with a link and without the address. Each leaves an `erp.account.address_told` line on `erp_audit_log`, which nothing empties; the next digest reads it. No column was needed.
- The line holds 4 hex digits of a keyed hash of the address, too short to name one. Another contact address has another mark, so the account is named again; one address in 65,536 would be missed.
- Written only when the e-mail went. With the digest's e-mail off, or without the audit trail's table, none is named and none is marked: the filter shows them.

## What does the API answer?
- `contact_email` beside `email` on `/erp/accounts` and in MCP: null without `customers:read`, for a contact the key's owner may not open (`pg_contact_owner_sql()`) and without a contact; '' for a contact without an address. Pinegrap AI reads for the person who asked (`erp_api_accounts_list_for()`, `…_get_for()`). A contact's change does not move the account's `updated_at`.

Tests: `tests/erp_account_address_test.php`.

Related: docs/memory/erp/erp-account-postal-address.md, docs/memory/erp/erp-account-contact-link.md, docs/memory/erp/erp-invoice-mail.md, docs/memory/erp/erp-overdue-reminders.md
