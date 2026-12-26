---
name: erp-reconciliation-two-sums
description: The ERP reconciliation letter asks for the debt and each held deposit by itself: which sums, their currency, where the net stands, saved templates, API fields, the 400-row fold
---

## Which sums does the letter ask the other side to agree to? (#21690)
- Architect (2026-12-26): a deposit that is to be given back is no payment of the debt and stands on an account of its own in both sides' books, so each is asked for by itself and the net only explains. Before, the letter asked for the net: with 600.00 owed and 300.00 held it asked for 300.00.
- First "Without the deposits:", the ledger's balance less `erp_held_deposit_position()`, also when it is 0.00. Then each deposit in its own currency, never added: "Deposit we hold for you:", or "Deposit you hold for us:" for one left with a supplier.
- The debt is told as the letter always tells a balance: in the store's currency, with the figure in the account's own beside it. It is not split by the currency of its invoices.
- Code: `includes/erp/reconciliation_sums.php`, loaded by what writes a letter. `erp_reconciliation_sums()` is null while nothing is held; the letter is then the old one, word for word.

## Where do the sums stand?
- In `letter.sentence`, which ends on "The closing balance of … is what is left when the deposits are counted too."; so a template the shop saved, and the e-mail, tell them.
- In the built-in template also in the balance box and in the reply: agree, not agree and their own figure once for each sum (`letter.has_sums`, `letter.sums`). A saved template keeps its one reply row.
- `label.intro` and the reply terms speak of "each of these sums". `letter.balance`, `.side` and `.closing_balance` stay the ledger's.
- The Balance card of the Reconciliation Letter screen leads with the debt, then the deposits, then "Closing Balance".
- `GET /erp/accounts/{id}/reconciliation` answers, beside the file, `owed`, `owed_fc`, `held_deposits`, `balance`, `balance_fc`, `currency` and `as_of`.

## What becomes of the other side's answer?
- Nothing records it: the reply comes by e-mail or on paper. `erp_reconciliation_log.balance_base` of a letter sent is the ledger's balance, as before; the kept PDF shows the sums. A letter already sent stays as it went.

## What happens past 400 movements?
- The payments and the deposits are cut each by itself, by the statement PDF's rule (`erp-statement-papers-held-deposit.md`). Before, the earliest rows were cut whatever they were: with 420 deposits the line "Total owed, without the deposits" was gone and the opening balance held a part of the deposits.

Tests: `tests/erp_reconciliation_two_sums_test.php`.

Related: docs/memory/erp/erp-reconciliation-letter.md, docs/memory/erp/erp-held-deposit-readers.md, docs/memory/erp/erp-held-money-named.md
