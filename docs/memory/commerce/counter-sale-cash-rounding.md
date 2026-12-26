---
name: counter-sale-cash-rounding
description: A cash payment is rounded to the smallest coin of the currency it is paid in: which payments and refunds, the one list of rules with its sources, what the ERP writes, the switch
module: cash_rounding, local_order
---

## What is rounded at the till?
- Architect (2026-12-24, after Shopify POS): cash only, on the total after tax. The order and its invoice keep their amount; the difference stands apart as a `writeoff` row of `erp_account_transactions` with a `doc_type` of its own.
- Every other payment stays exact. A split payment rounds its cash part only; a refund paid in cash is rounded by itself. Before, 257.84 CHF was asked in cash and every cash sale left a difference in the drawer.

## Whose rule holds?
- The currency the cash is paid in, not the shop's country; the euro alone goes by the shop's country (`pg_erp_store_country()`).
- One list: `pg_cash_rounding_rules()` (`includes/fn/cash_rounding.php`), the official page and the day beside each line. A currency joins it only with a page that was read. TRY, USD, PLN, SGD and HKD have none.
- CHF goes down, not to the nearest: SECO says the cash total is rounded down and that rounding up would make the shown price misleading. NZD: the middle (5 cents) is the shop's own policy; down here.
- A refund where the rule favours the buyer goes up instead (CHF, the middle of NZD): nobody gets less than owed (coordinator, 2026-12-24).
- An amount that would round to 0 is taken as it is.
- `cashOf()` in `add_order.js` is the script's twin; a test holds both to the same cases.

## What does the ERP write?
- `erp_post_receipt()` does it for every caller: the receipt is the cash in the till, `erp_cash_rounding_post()` (`includes/erp/cash_rounding.php`) writes `kind = 'writeoff'`, `doc_type = 'cash_rounding'`, `doc_id` = the till movement.
- Rounded down, that credit is allocated to the invoice. Rounded up, only the exact amount is allocated and a debit takes the rest off the account; `erp_txn_unallocated()` does not call it waiting money.
- It finds a rounding by itself when the cash is what the open amount of the sales invoice rounds to, so a "Collect later" sale paid later through Record a Receipt or the API is settled in full too. Any other figure is a part payment. A split part and a refund name their exact amount in `rounded_from`.
- A deposit without an invoice and a payment to a supplier are never rounded.
- A cancelled receipt, or its allocation taken off, takes the rounding back with an opposite row of the same `doc_type`.
- The amount an order was given back counts exact (`erp_cash_rounding_exact_rows()`), so nothing stays owed by 0.04.

## Where does it show?
- Profit and loss: the line "Cash rounding", a gain or a loss, only when the period has one; a sheet of the accountant's pack. Not under "Small remainders given up", and `erp_remainder_limit` is not asked.
- Create Order: "Cash to take: … (rounded)", the change from the rounded sum; the printed order: Total, Cash rounding, Paid in cash. Also the order, the receipt and the invoice screen.
- What the drawer should hold is the till's balance and Cash Book. There is no count of the drawer in the product (2026-12-24).
- `POST /orders`: `cash_to_take` and each receipt's `cash_rounding`; a `received` of the exact total is still taken.
- Xero and QuickBooks get the receipt's own allocation: rounded down, their invoice stays open by the difference.

## What with the ERP off?
- No receipt is written: only the asked sum changes, and the Site Log names both. The print from the sale's own card shows the rounding (`cash=1`); a later print does not know the way of paying.

## Can a shop switch it off?
- Site Settings › Accounting › Sales, "Round cash payments to the smallest coin": `cash_rounding` = `off` in `config_text`. No row means on, on a running site too. Drawn only where the shop takes a currency with a rule.

Test: `tests/cash_rounding_test.php`. Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/erp/erp-close-remainder.md
