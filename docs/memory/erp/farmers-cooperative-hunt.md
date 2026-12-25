---
name: farmers-cooperative-hunt
description: Bug hunt of a farmers' cooperative (2026-12-25, #20539): growers' deliveries, the monthly statement after 12 per cent, a debt taken off, two growers of one name, a member who left, a corrected price
---

## Which story was walked?
- A sandbox in Austria (euro), the ERP on. Growers are supplier accounts, one of them customer and supplier; two are called Johann Huber, one without a tax number and one who left (passive).
- Each delivery is a purchase invoice with kilos, lot and the grower's own number; the 12 per cent and the crates and seed are sales invoices on the same account; the month is the Reconciliation Letter with its movements.

## What was fixed?
- Five forms listed two accounts of one name as the same words: Record a Receipt / Payment, the cheque form, the bank statement, the purchase order and quote forms, the shared prices of Account Prices. The city, tax number or `#id` now stands beside such a name (`erp_account_list_labels()`), also on the bank line's "Record for …" button.
- The statement named a return to a supplier by our number alone; it names the supplier's invoice the goods were given back from (`erp_statement_supplier_numbers()`).
- A bank line naming a member who left was suggested for the other account of that name, also when the line carried the first one's tax number, and Record the N suggested lines would have paid them (`erp-bank-statement-suggestions.md`).
- An imported accounts row with only a name two accounts share was written on the first of them (`erp-account-csv-import-reading.md`).

## What read clean?
- A delivery is found by lot, supplier's number, name and tax number in the invoice list; the same supplier's number on two accounts is no duplicate.
- Part of a delivery refused: a return of 12.4 kg, one balance after it. Commission and crates come off what the grower is owed; one balance for the grower who also buys.
- A draft at price 0 waits until the price of the day is known. Kilos to four decimals; the unit stock says what it cannot hold.
- One payment over two bills with its suggestion; a price corrected after the statement and the payment (return and new invoice): both months' statements add up, the freed money is named, aging agrees.
- A payment to a passive member; My Invoices of a member who only sells to the firm; the Accountant screen, Profit and loss.
- Read in the code only: the store's account limit and account prices, linking a contact to an account.

## What was left?
- Not built: a settlement run over all growers, a bonus by turnover, one invoice a month over many orders. The per-grower commission is typed.
- A purchase issued at price 0 pulls the average stock cost down; keep the delivery a draft until it is priced.
- The aging report and its CSV list two accounts of one name by name alone.
- A bank line whose name fits two accounts still falls back to the one open invoice of its amount, which may be a third account's; the screen names the reason.
- Unit prices finer than a hundredth: #20505.
- Not walked again here: the weekly box with its skip, sale by weight, the stall's counter; their own hunts read them.

Tests: `tests/erp_same_name_accounts_test.php`, `tests/erp_statement_supplier_number_test.php`, `tests/erp_bank_statements_hunt_test.php`, `tests/erp_accounts_reimport_test.php`.

Related: docs/memory/erp/erp-account-csv-reimport.md, docs/memory/commerce/produce-wholesaler-hunt.md
