---
name: erp-open-deposit-note
description: The note on an open ERP invoice naming the account's receipts no invoice has taken (a deposit, an advance to a supplier): how much is held, which receipts, currency, rights, many receipts (#19475)
---

## What does an open invoice say about a deposit?
- Under the figures of the Settlement card of Edit Invoice, a note says how much the account holds that is not tied to an invoice, and names the receipts, each a link to its screen, where "Allocate to open invoices" is. Nothing is allocated by itself (`erp-invoice-settlement.md`).
- Before #19566 the card read only Paid and Outstanding, and a deposit taken before the invoice was asked for again unless somebody remembered it (#19475).
- Code: `includes/erp/open_deposits.php` (`erp_account_open_deposits($account_id, $currency, $is_sales)`, the one definition of money no document has taken, for any caller; `erp_open_deposits()` asks it for an invoice; `erp_open_deposits_html()`). It returns `total` (the credit), `named` (the part on receipts), `count` and the first `rows`. Test: `tests/erp_open_deposits_test.php`.

## How much does the account hold?
- `erp_open_deposit_credit()`: what is open on its sales invoices, less what is open on its purchase invoices, less the ledger position (debit less credit). The balance alone does not say it: an invoice open at 4,260 beside a deposit of 1,000 is a balance of 3,260, a debt.
- That credit is the total, also where no receipt has money left: an invoice paid and then returned in full, or an opening balance in the customer's favour, beside an open invoice. The receipts name a part of it; the rest is one line, "From a return, an opening balance or another entry", with no word of allocating. The part a return left on another invoice names that invoice, where it is freed (`erp-free-over-allocated.md`).
- An unmarked receipt paid back by a payment still reads as unallocated on its own screen, but the credit is gone; a debt without an invoice (an opening balance) takes from it too.
- `fx_diff` rows are left out: they square the base value of a document in another currency.

## Which receipts are named?
- The newest first, up to the credit. Nothing ties a payment back to the receipt it returns, so a receipt whose left amount went the other way on the same day or later comes last (`erp_open_deposit_pick()`).
- Left out: a cancelled receipt, and both movements of a bounced cheque or note (they take no allocation, `erp-cheques.md`).
- A movement marked "Deposit, to be given back" is not among them: it has a note of its own (`erp-held-deposit.md`). The deposits meant here are advances for an invoice to come.
- A receipt taken for another order than the invoice's names that order: its money waits for that order's invoice.
- Five are shown (`ERP_OPEN_DEPOSITS_SHOWN`), the rest is a count that links to the account; the total covers all. Only the ids, dates and amounts of the others are read (20,000 receipts: about 0.2 s and 21 MB).

## What about a purchase invoice, another currency, a missing right?
- A purchase invoice names the payments made to the supplier in advance, in their own words; an account that is both customer and supplier is worked out from both sides.
- Only money in the invoice's currency (`erp_fx_money_currency()`), whatever the account's is: a receipt in another one cannot close the invoice. So a euro deposit is not named on a dollar invoice, and a deposit paid back in another currency still is.
- Without the cash right the receipts are plain text and the line about allocating is left out; the read-only accountant with the cash right gets the links without that line (`ui/erp-link-rights.md`).

Related: docs/memory/erp/erp-invoice-settlement.md, docs/memory/erp/erp-settlement-allocation-refusals.md, docs/memory/ui/erp-link-rights.md
