---
name: erp-account-contact-holder
description: Whose an ERP account is when its contact number was given out again: the card, the day of the account, undecided accounts, orders older than the number's day, the two buttons on the account form
module: contact_account
---

## Which contact is an account of?
- Architect (2026-12-31): 1. the contact's card names the account: theirs. 2. The card is silent and the day of the number is known (`docs/memory/core/contact-number-since.md`): an account newer than it is theirs, an older one the earlier holder's. Two or more newer ones: undecided. 3. No day: undecided, nobody guesses.
- A number never given out again: the account the card names; with a silent card it is undecided too, as no day is known. Lists ask for all their contacts at once (`pg_contact_accounts()`): no query per row.
- The day of an account is its latest `contact_link` audit line, else the day it was opened. The line holds numbers only.
- Limit: a link made before those lines were written has none. An old account linked by hand to a newer contact counts by the day it was opened, unless the card names it.

## Which function is asked?
- `pg_contact_account_id()` the contact's account; `pg_contact_accounts()` for many; `pg_contact_account_all()` and, for a list, `pg_contact_accounts_all()` where every account of the contact counts (lead records, opening balances, a person's records); `pg_contact_account_holder()` and `pg_contact_of_account()` from the account's side; `pg_contact_account_held()` for what an account forbids (deleting, merging).
- A query of its own by `erp_accounts.contact_id` breaks the closed list in `tests/contact_account_test.php`.

## What happens while an account is undecided?
- No account is opened for the contact, automatic invoices and receipts wait, and staff get the usual refusal notice with the account's number (`account_undecided`).
- The account form shows no linked contact but a notice with "Link the contact" (writes both sides) and "Not this contact's" (the account lets go of the number). A plain save changes neither side.
- API `PATCH /erp/accounts/{id}`: only a `contact_id` that was sent is a choice; sending the same number links it deliberately.
- The offers to take over the contact's e-mail and postal address (`erp_account_address.php`, `erp_account_postal.php`) come only where the card names the account.

## What do the lists and forms show?
- The account list joins the contact `pg_contact_of_account()` answers (`pg_erp_account_list_from()`), so its sort and search follow it.
- Create Account opened from an order is filled only when that order may open an account (`erp_account_form_prefill()`); "Open accounts for … contact(s) with orders" counts orders of the present holder alone.
- Orders without an Invoice, the order picker of Invoice an Order and the order list of Delivery Notes keep an order older than the number's day and name it by its own billing name; the counts hold it too.
- The card of a change proposed on an account names its contact by the account's own day (`pg_contact_account_had()`), the new contact by the proposal's; else the number alone.
- An order is part of the opening balance of the account it had on its day (`erp_opening_covers_order()`).

## Who repairs a silent card?
- Only a writer that looked for the account in order to write (`erp_account_for_contact()`), and only where the days decided. Lists and reads never write.

## Which account does an order older than the number's day go to?
- Architect (2026-12-31): `pg_contact_account_of_order()`: the one account that carried the number then and that the card does not name. None or several, or no day known: no account is opened, the order waits for a person (`order_before_contact`).

Tests: `tests/contact_account_test.php`, `tests/contact_account_readers_test.php`, `tests/erp_account_card_write_test.php`, `tests/contact_merge_earlier_holder_test.php`.

Related: docs/memory/erp/erp-account-contact-link.md, docs/memory/erp/erp-account-contact-link-writers.md, docs/memory/core/contact-merge-earlier-holder.md
