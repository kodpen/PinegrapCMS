---
name: erp-late-paying-customer-hunt
description: Bug hunt over one year of a trade customer who buys on account and pays late (2026-12-23, #19078): where one balance is read, what was fixed, what read clean, what was left
---

## Which area was hunted?
- One year of a customer account walked on a sandbox: orders on account, the credit limit, part payments, returns, the statement, aging, reminders, the reconciliation letter, My Account and the API. After each step the same balance has to stand in all of them.

## What was fixed?
- My Account's balance of an account kept in another currency counted only the movements in that currency: a euro account paid in dollars read as owing the euros. `erp_storefront_balance()` gives the own-currency figure only while nothing of another currency is on the account (`other` of `erp_reconciliation_balance()`, exchange differences left out), else the base balance; also the base balance with foreign currencies switched off.
- The reconciliation letter said "that is {amount}" of the own-currency figure in the same case (`erp-account-fc-position-side.md`).
- Record a Receipt / Payment opened for a passive account came up on "Choose an account". The chosen account stays, marked Passive (`erp_invoice_form_keep_account()`).
- The API's `balance_fc` of an account kept in the home currency is its `balance`; one euro payment made them differ, and `with_balance` listed a square account.

## What read clean?
- One balance on the account, the statement, the letter, My Account and the aging report after: a payment over one and a half invoices, the same payment entered twice and cancelled, a part return after part was paid, a receipt cancelled later, an order's invoice cancelled, 0.03 left on a passive account.
- "Put it on my account": two orders placed as the customer, counted until invoiced; the limit lowered below what is owed, raised, set to 0.
- The turn of the year: the opening balance of the new year is the closing balance of the old one; invoice and return numbers start again.
- Reminders: each overdue invoice told once, a second run says nothing.

## What was left?
- The credit a return leaves on a paid invoice stays in that invoice's allocation; a later invoice reads overdue at a balance of 0 until somebody frees it: `erp-free-over-allocated.md` says how (#19117 is closed).
- The late fee's default start is the first day of the fiscal year, so the past year's days drop out; the panel names them (`erp-late-fee-left-out-days.md`).
- My Invoices said "Paid" of an invoice returned in full and never paid: fixed, `erp-storefront-hunt.md`.
- Not tried: a real mail server, SMS, an e-document provider, orders typed on the counter sale screen.

Tests: `tests/erp_storefront_balance_test.php`, `tests/erp_api_account_balance_test.php`, `tests/erp_reconciliation_fc_side_test.php`, `tests/erp_receipt_form_test.php`.

Related: docs/memory/erp/erp-credit-limit-and-on-account.md, docs/memory/erp/erp-invoice-settlement.md, docs/memory/erp/erp-overdue-reminders.md
