---
name: erp-no-till-hint
description: What the ERP till pickers say when no usable till is set up (erp_no_till_hint()): the screens, who reads the link Open a Till and who a sentence, why the save's refusals stay.
---

## Why does a till picker need a hint?
- Tills are opened only by hand on `add_erp_till.php`; no starter dump, installer, migration or API call inserts into `erp_cash_accounts`. A fresh ERP has none, so every picker held only its placeholder (Bank statements: no option at all) and the save was refused with "Choose a till or bank account." or "Choose the bank account.", asking for a choice the list could not give. The usual first visit is the invoice's Record payment button.

## What does the screen show now?
- `erp_no_till_hint($usable_count, $kind)` in `includes/erp/cash.php` returns one `form-text` line that ends in `erp_till_open_way()`, or `''` when the picker offers enough. Each screen counts the rows of the same active-till query that fills its picker (`$till_count`).
- `'till'` (one needed): `add_erp_receipt.php`, `erp_bank_statements.php` (inside the upload form), `add_erp_expense.php` (in `#erp_expense_pay_now`; the last-till prefill of `tests/erp_expense_prefill_test.php` is untouched).
- `'transfer'` (two needed, under To till): with one till both selects offer the same till, so it says a second till is needed.
- `'cheque'`: `erp_cheque.php`'s bank select leaves out the cheque's own till (`portfolio_till_id`), so the hint says no bank account is set up besides it; it sits in `$bank_field` (At the bank, Collected, Paid).
- Not added: `erp_cash.php` (its toolbar has Open a Till), `erp_cheques.php` (Kept in already says to add one), `edit_erp_expense.php` (its own alert when `$till_count === 0`), the counter sale (`local_sale.php` note).

## Who reads the link?
- Who may open a till: `erp_can_record_receipt()` asks what `add_erp_till.php` asks (the ERP right with "See cash and bank", and not the read-only accountant, whom that screen refuses on arrival even with the cash right).
- Anybody else reads, in place of the link, who can open one: a manager, or somebody with the right "See cash and bank" whose ERP right is not read only.
- `erp_till_open_way($url)` is the one place that draws either. `erp_no_till_hint()`, `erp_receipt_no_till_hint()` and the Automatic receipts card (`includes/erp/auto_receipts.php`, which ERP Settings draws for a person with the settings right alone) end in it; a new empty state does too, and no caller asks the right itself.
- Where such a person meets the sentence: the Automatic receipts card of ERP Settings. Add Expense keeps the till row in its page but hidden for them; the other callers refuse them, draw no form for the read-only accountant, or ask for no till (the bulk Payment Received window).
- Before (#24146) the link stood there for every reader and ended in "Access denied." for a person without the cash right.

## Why are the refusals unchanged?
- "Choose a till or bank account.", "Choose both accounts.", "Choose two different accounts." (`cash.php`) and "Choose the bank account." (`bank_import.php`, `cheques.php`) are also the API's answers; the screen gets the hint, the shared text stays. Test: `tests/erp_till_empty_hint_test.php`.

Related: erp-expenses.md, erp-cheques.md, erp-bank-statement-lines.md
