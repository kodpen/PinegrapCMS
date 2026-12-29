---
name: erp-held-deposit-readers
description: Who reads the mark of a deposit that is to be given back: it covers nothing in reminder, Aging, late fee, forecast, credit limit and returns, and where it is named on a line of its own (#20387)
---

## What does it not cover?
- Nothing: the overdue reminder, Aging, the late payment fee and the reconciliation letter weigh the debt whole. Before, a tenant behind with the rent who had left a deposit got no reminder and no late fee.
- One fragment keeps it out: `erp_held_deposit_free_sql()`. It counts of a deposit only what a document was given, and stands in both definitions of the money no document has taken (`erp-money-on-account.md`). The late fee's day-by-day history leaves the marked row out and counts what was set against an invoice from that day.
- An order's "still owed back" guess and the store credit left on an account leave it out too (`erp_held_deposit_position()`).
- What a return of an order gives back (`pg_return_moved_money_sql()`): of a deposit only the part standing on that order's invoice is the order's money, never what is still held. The cash forecast keeps the whole invoice as money to come.
- The credit limit weighs the debt without it too (`erp-credit-owed.md`). The account's balance is the ledger's and still holds it.

## Where is it named?
- On a line of its own, per currency, never added to other money: Aging (under the table; "Deposits held" in the file), the ERP Dashboard's overdue accounts ("Deposit held", under "Unallocated"), the Balance card of Edit Account, an open invoice, the reminder and the staff's digest, the late fee panel, the letter, My Invoices (token `__held_deposit`, flag `has_held_deposit`), the invoice's e-mail (the invoice's currency alone).
- Beside a balance printed alone (`erp_held_deposit_beside()`): `erp-held-deposit-beside-balance.md`; in the accountant pack: `erp-accountant-pack-deposits.md`.
- The Statement of Edit Account, its PDF (`erp-statement-papers-held-deposit.md`) and the letter's movements (`erp_held_deposit_statement()`): the payments, "Total owed, without the deposits", then the deposits, ending on the ledger's balance. What was set against an invoice is a payment there from its day; what was taken back from one has its own line on the day it was taken back ("Deposit of receipt #12 taken back from invoice INV-7"), the amount in the other column and never below 0.

## Whose is the exchange difference of a deposit given back at another rate? (#21504)
- The deposit's. Its row is ordinary (`fx_square`, `held_deposit` 0), so the part is worked out at reading, for rows already on a site too: once a standing difference counted a give-back (`erp_held_deposit_squared()`, the rule of `erp_fx_square_holds()`), the deposit is worth its unreturned part at its own rate (`erp_held_deposit_worth()`).
- The deposits' difference is written when they come to zero by themselves, whatever invoices are open (`erp-fx-two-positions.md`). The rest is ordinary money, and the two are always the ledger's balance. Nothing held: "without the deposits" is the balance. Before, the difference stayed in it for good, in the statement, the next letter and the credit limit.
- The statement moves the deposits' part under the deposits, splitting an older row an invoice shares. Until a difference is written (a deposit still held, or `erp_fx_auto_diff()` off) what the rates left stays with the deposits. Aging counts no exchange difference.

## What does a new reader of an account's money do?
- Money no document has taken: `erp_aging_unallocated()` or `erp_account_open_deposits()`, which leave deposits out. What an account owes: `erp_credit_owed()`. A query of its own over receipts leaves out `held_deposit` rows (`erp_held_deposit_ordinary_sql()`).
- The mark stands on the ledger row, not on the till row.

Tests: `tests/erp_held_deposit_test.php`.

Related: docs/memory/erp/erp-held-deposit.md, docs/memory/erp/erp-credit-owed.md, docs/memory/erp/erp-money-on-account.md, docs/memory/erp/erp-open-deposit-note.md, docs/memory/erp/erp-held-money-named.md
