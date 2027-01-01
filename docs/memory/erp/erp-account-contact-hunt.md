---
name: erp-account-contact-hunt
description: Bug hunt of whose an ERP account is, where contact and account meet: merge, account form, overdue reminder, quote flow; what read clean, an old site, speed, what was left
module: contact_account
---

## What was fixed? (PR #23962)
- Merging a contact with two accounts turned the kept contact's card to the account with the lower number, not to the one the merged card named: later orders were billed to the other account. Now the named one stays (`pg_contact_holders_move()`). Two accounts under one number can come from two orders of a new customer at one moment, before the contact's row was held.
- A refused save of Edit Account leaves the contact as the form was drawn (`erp_account_form_contact_shown()`): only a person who picks a contact links one.
- An overdue reminder of an account without a phone did not go to its contact's mobile when the account was opened before the day of the contact's number, though staff had linked the two. It asks the shared rule now (`pg_contact_accounts_theirs()`).
- A flow about a quote took such an account as one without a contact, so nothing that needs a contact's yes went out.

## Does an old site read undecided after the update?
- No. 2026.4.4 and 2026.4.10 (read) already wrote the contact's card with the link, for an order's account and on the form: 9,000 accounts whose card names them all read as their contact's.
- What leaves a silent card: a write that failed half-way, a number given out again.
- 2026.4.10 did not move the account of a merged contact: it still carries the deleted contact's number, and the contact that stayed has none.

## What does an undecided account do to an order? (tried)
- The invoice is refused with the account's number; "Link the contact" on Edit Account, and the same order is billed to that account at the next try. Nothing tries again by itself: the order card's Issue the Invoice does.

## How fast is it?
- 10,000 accounts, 1,000 of their contact numbers given again, 500 silent cards (MariaDB): the account list's 50 rows 0.015 s, `pg_contact_accounts()` for all 0.05 s, `pg_contact_accounts_all()` 0.07 s, why each of 10,000 contacts is not deleted 0.13 s in 24 queries. No query per row. (confirmed 1, 2026-12-31)

## What read clean?
- The member's account, agreed prices, on-account payment, counter sales, returns, store credit, automatic receipts, delivery notes, opening balances, the account list, the API's list and change, the change card, account import (it names no contact), the readers with the ERP off (they ask for the table first).

## What was left?
- An account of a deleted contact that shares the number with a second one is undecided, and its notice offers "Link the contact", which is refused as there is no contact. "Not this contact's" on one of them settles both.
- An account moved by a merge gets no `contact_link` line, so its day stays the one it was opened. The card names it; it matters only for a second account of the merged contact under a kept number that was given again.

Not tried: a checkout by a signed-in member, Paraşüt and İşbaşı (read alone). Xero and QuickBooks: `commerce/accounting-after-december-hunt.md`.

Related: docs/memory/erp/erp-account-contact-holder.md, docs/memory/erp/erp-account-contact-link.md, docs/memory/core/contact-merge-earlier-holder.md
