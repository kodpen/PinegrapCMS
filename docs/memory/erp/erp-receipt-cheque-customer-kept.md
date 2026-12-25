---
name: erp-receipt-cheque-customer-kept
description: Whose name and tax number a receipt, payment, cheque or note shows after the ERP account is renamed: its own copy; when it is taken, older rows, cancellations, screens that keep the present name
---

## Which name does a receipt, a payment, a cheque or a note show after the account is renamed?
- The one it was written to: name and tax number as the account read when the row was saved, in `account_title` and `account_tax_number` of `erp_cash_transactions` and `erp_cheques`. Before, last year's receipt took a new firm name or a married name from today's account.
- Owner (2026-12-24): the row keeps its own copy, as the invoice does (`docs/memory/workflow/decisions-made-schema-97.md`, poll 434).

## When is the copy taken, and by which code?
- In the row's own INSERT, by `erp_account_copy($table, $account_id)` (`includes/erp/account_copy.php`): `erp_cash_post()` for every till movement, `erp_cheque_create()` for the cheque. No code changes a saved row's account, so nothing rewrites the copy.
- A row without an account (a transfer between tills, an expense, whose supplier is in its description) keeps both empty.
- A cancellation of a receipt and the bounce of a cheque carry the copy of the row they take back (`erp_account_copy_held()`, handed over as the movement's `account_copy`), an empty one too: both rows then read the account alike.
- A cheque passed on is a payment to the second account and copies that one. The cheque's columns are of the account that gave or received it; `endorsed_title` is the second account's name today.

## What does a row from before the update show?
- Its copy is empty, so it follows the account as it is today, name and tax number together, until a data step has filled the older rows. An empty copy is a normal state.
- A copy with a name and no tax number is whole (a person, a US firm): it never takes today's number.

## How does a reader show it?
- `erp_account_copy_select($table, 'c', 'a')` after the star: the two columns under their own names, resolved. `a.title AS account_title` beside these tables hides the copy, as PHP keeps the last column of a name; the test refuses it.
- A search uses `erp_account_copy_search_columns()`: the old name and the present one both find the row.
- Both ask whether the columns are there: code runs before the site's update does.

## Which screens keep today's name?
- Those about the account as it is now: its own page, aging, reconciliation, credit limits. They read `erp_accounts` and not these rows.

## What does erasing a person's data do to it?
- Both tables follow the invoice's rule (`pg_privacy_erase_tables()`): the name becomes the erased one, the number empty; amount, till and dates stay.

Tests: `tests/erp_receipt_cheque_customer_kept_test.php`. Related: docs/memory/erp/erp-waybill-customer-kept.md, docs/memory/erp/erp-cheques.md
