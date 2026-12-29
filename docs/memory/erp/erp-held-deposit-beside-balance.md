---
name: erp-held-deposit-beside-balance
description: Screens that print an account's balance alone (contact card, counter sale, Accounts list, quick look) name the deposit held in it and who owes whom without it (#22973)
module: person_records, erp_account_list
---

## Why does a balance need a second figure?
- The ledger's balance holds the deposit. A customer who owes 75.00 for a repair and left 100.00 for a rented bike read "25.00 you owe" at the counter: staff could hand out money and never ask for the repair.
- The balance stays the ledger's. Beside it stands "Deposit held, to be given back: 100.00. It covers no invoice. Without it: 75.00 owes you."

## Where does it stand?
- Under the balance on the contact's "Linked records", on the counter sale's "Ledger account" card and in the quick look of an account; in ERP > Accounts a pill "Deposit held" beside "owes you / you owe", with the sentence as its title and in hidden text.
- In the accountant's pack: "Account balances" has four more columns (the deposits held, those left with suppliers, what is owed each way without them) and the Summary the same sums, only when an account holds one at the period's end (`erp_accountant_balances()`). An account whose deposit equals its debt has a zero balance and is listed.
- Edit Account, Aging and the statement have lines of their own (`erp-held-deposit-readers.md`).
- In the Workspace: on the `#` chip and card of a current account and under its balance in a channel's customer card (`ws_erp_deposits_beside()`), `deposit_text` in the API's channel customer. The assistant reads `held_deposits` by itself.

## What does it cost?
- `erp_held_deposit_beside()` takes the balances of a whole list and asks one query when none of them has a deposit, two or three when some do, whatever their number. A deposit left with a supplier reads in the supplier's words.
- It is in the base currency, as the balance is, with the deposits' part of the exchange differences (`erp_held_deposit_worth()`).

Tests: `tests/erp_held_deposit_test.php`, `tests/erp_drawer_hunt_test.php`.

Related: docs/memory/erp/erp-held-deposit-readers.md, docs/memory/erp/erp-credit-owed.md
