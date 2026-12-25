---
name: importer-quarter-hunt
description: Bug hunt of a firm that buys abroad in foreign money and sells at home, a quarter long (2026-12-25, PR #20438): what was fixed, what read clean, how costs beside the goods are entered, what was left
---

## What was walked?
- One quarter on a sandbox, three times: a firm in Türkiye (lira; makers in dollars and yen), in Japan (yen; a maker in euros) and in Germany (euro; dollars and yen), with rates that move every day. Opening debt, a purchase order changed twice, two advances, goods in two parts, freight, duty and insurance, payments short and too large, one undone, a return, sales at home and abroad, a transfer, a dollar statement, the quarter's reports, the period lock.

## What was fixed?
- Aging, Cash forecast, the dashboard and the overdue amounts gave a foreign invoice paid in part a wrong home figure: `erp-aging-and-due-date.md`.
- New orders, invoices, quotes and payments of an account kept in dollars started in the home currency, and a last cost in liras stayed as the same number of dollars: `erp-document-start-currency.md`.
- Edit Account said "The account holds $1,210.48 that is not tied to an invoice yet" of a maker the firm owed that sum from before. On the side a supplier or a customer does not have, only money on a receipt or payment is named (`erp_over_allocated_account_held()`).
- The refusal of an expense's tax that does not fit its rate named the figure in the home currency on a dollar expense.
- Tests: `tests/erp_importer_quarter_test.php`.

## What read clean?
- Average cost and stock value at each invoice's own rate, also after a return; Profit and loss, VAT report, accountant's pack and stock screen agree to the kuruş, whole yen in Japan.
- Exchange differences of an invoice closed in parts, reversed with an undone payment, written again; the account at zero dollars; the home currency advance stays apart.
- The transfer's difference, the statement's matches and suggestions, the letter, the period lock on payments and cancels.

## How are costs beside the goods entered?
- Freight, duty and insurance are purchase invoices without a product, or expenses: a cost of their month in Profit and loss. They are not spread over the goods, so a piece's cost, the stock value and Profitability leave them out.

## What was left?
- A forwarder's bill that mixes import tax and services is entered as two expenses; the tax alone has its own switch: `erp-expense-tax-only.md`.
- A payment from a home currency account does not lower a dollar account's dollar balance: the way is a transfer to the dollar account, then the payment.
- The reconciliation letter's running balance is in the home currency, the maker's own beside each movement.
- The cash forecast counts open foreign invoices but no foreign till, and says so.

Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/erp/erp-fx-square-account.md
