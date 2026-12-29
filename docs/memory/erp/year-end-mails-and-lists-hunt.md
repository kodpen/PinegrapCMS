---
name: year-end-mails-and-lists-hunt
description: Bug hunt (2026-12-28) of the Customers Report, the daily digest, the overdue mails and the lists' Excel files on one shop's December: what was fixed, what read clean, how the figures differ
---

## Which shop, and what was read?
- One German shop's December and first ten days of January: 18 orders with a subscription, an exchange, a gift card, a deposit, a USD order, part and whole returns, cancellations. Each figure was worked out by hand from the orders first.
- Customers Report (Value, Rhythm, its Excel file) after its job; the digest's order rows; the overdue digest and the customer's reminder; the Excel files of Orders, Contacts, Products, Gift Cards, Invoices, Accounts, Tills, Stock and cost, Aging, Cash flow and the orders export.

## What was wrong?
- The ERP's Invoices list showed a return invoice as a sale: "Sales", "Issued" and a total without a sign, on the screen and in the Excel file, where the Total column of a shop with one currency adds it to the sales. Direction now has "Return" beside it, as Quick look, the accountant's screen and the CSV export's Type column say it.
- The Workspace's customer history called a return invoice "Invoice" or "Purchase invoice"; it says "Return invoice".

## Why has a return no minus sign in the list?
- The document's own total has none, and the CSV export writes it so beside its type. Who wants the net takes the Profit and loss or the VAT report, or searches for `!return`.

## What read clean?
- Customers Report: each customer's orders and value less what the refund or the return invoice gave back, whichever is more; an exchange counts on its first order; orders with no e-mail and no contact are named under the figures.
- Reminder and digest: the open documents, the money the account holds and what is left to pay equal the Aging report's row.
- Digest: names a paid order only once it has waited over two working days, and none older than thirty days, as the Operations Desk does.

## Which figures look wrong and are not?
- The orders export and the Orders list's file leave cancelled orders out while the list stands on its first view (complete or exported).
- One foreign document keeps the money columns of a file as text (`ui/list-view-export-erp-values.md`).
- Stock history is empty in a shop without stock locations: the ERP's own movements are on Stock and cost.

## What was not looked at?
- The digest as Claude writes it: only the rows it is given.

Tests: `tests/list_view_export_values_erp_test.php`, `tests/workspace_customer_history_test.php`.

Related: docs/memory/commerce/customer-value-return-invoices.md, docs/memory/erp/erp-overdue-hunt.md, docs/memory/ui/list-view-export-erp-values.md
