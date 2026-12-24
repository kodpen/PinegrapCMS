---
name: erp-deposit-on-open-invoice
description: Edit Invoice, card "Settlement": an open invoice names the account's receipts (purchase: payments) with money tied to no invoice; the cap by the account's credit, the link
---

## What does the Settlement card say about a deposit? (#19475)
- Under the figures of an open invoice it names each receipt of the account with money left: number, date, description and what is left, in the receipt's own currency. A purchase invoice names the payments made in advance to the supplier the same way.
- Before, a deposit taken before the invoice was seen only on the account and on the receipt, and was asked for a second time.
- It only says so. Allocating stays somebody's decision on the receipt's screen, "Allocate to open invoices" (erp-invoice-settlement.md).

## Which receipts are named?
- `erp_open_deposits()` in `includes/erp/open_deposits.php` reads them: same account, the direction the invoice can take, a currency the invoice can take (`erp_fx_money_currency()`), money left. A cancelled receipt and those of a bounced cheque or note are left out.
- A paid, cancelled or draft invoice, one with nothing outstanding and a return ask no query.

## Why is the amount capped by the account's credit?
- A receipt paid back by a payment, or one that covered an opening balance, still reads as unallocated: no settlement row ties the two.
- `erp_open_deposit_credit()` works the credit out from the ledger, never from the cached balance: what the open invoices ask for, less what the account owes, per currency. Exchange differences are left out. A debt in another currency that no invoice explains (a deposit paid back in home money) is taken off at the ledger's own rates.
- `erp_open_deposit_lines()` gives the credit to the newest receipts first: older money is taken as used first.
- On an account that is customer and supplier at once, a customer's deposit and an advance paid to it cancel each other out, as they do in the balance.

## Who gets a link?
- Whoever may open the receipt screen (`erp_receipt_link_html()`); others read the same line as plain text.

## Does the API say it?
- No. The invoice's fields are unchanged; an integration reads the account's transactions.

Test: `tests/erp_open_deposits_test.php`.
