---
name: accounting-sync-on-behalf
description: Accounting sync: the account for lines marked "Paid on the customer's behalf" (fifth role, on_behalf), which documents wait for it, returns and refunds, Xero and QuickBooks (#22491)
module: accounting_sync_xero, accounting_sync_quickbooks
---

## Which account takes a line paid on the customer's behalf?
- Architect (2026-12-28, agent channel message 11578): one more role on the Connections page, as the Gift cards account (`accounting-sync-gift-cards.md`). Only a document with such a line waits while it is not chosen, named with its reason; everything else is sent as before. Booking it as income first is ruled out by "kept apart from sales" (`workflow/decisions-made-schema-116.md`, poll 518).
- Symptom before (#22491, PR #22537): the line stood on the sales account, so the books showed passed-on money as income while Profit and loss left it out.

## Where is it chosen?
- Both Connections pages, Connection details › Ledger accounts, "Paid on the customer's behalf" (role `on_behalf`, posted `xero_account_on_behalf` / `quickbooks_account_on_behalf`), kept in the sealed service entry. No schema change.
- Xero offers an active current liability or current asset (types CURRLIAB, LIABILITY, CURRENT) that is no system account (`SystemAccount`: Accounts Payable, Receivable, tax); it need not take payments. QuickBooks offers Other Current Liability and Other Current Asset.
- An account gone at the service: the page says to choose another; a document sent before that fails with the service's words, then Try again.

## Which line goes there?
- With the ERP on, the line's own mark (`erp_invoice_items.on_behalf`), invoice and return alike. With it off, the rule of the order's invoice: the product is marked and the order charged no tax on the line (`erp_on_behalf_order_lines()`).
- `pg_accounting_sync_line_role()` says the role of any line: a gift card product first, then the mark, else income. The line's tax goes as the document has it (none), so outside a US QuickBooks company the 0% rate must be matched.

## What does each service get?
- Xero: the same line with AccountID the chosen account; its item stays the product's.
- QuickBooks: the account is the item's, and one product can stand on marked and unmarked lines, so every marked line is on one item `pg-on-behalf` (pairing local_table `on_behalf`, id 0). Another account chosen moves the item (`item_account_on_behalf`).

## What waits?
- `pg_accounting_sync_on_behalf_waits()` in both `send_document` functions: invoice, order, return, refund and exchange. The payment of a waiting sale waits for the sale.

## Which account does a refund leave (ERP off)?
- The ones its sale was booked to. An order's line has no mark of its own and the product's may change, so the marked lines are kept as `item` pairings `order_items_on_behalf` (local_id the order line) just before the sale is sent; `pg_accounting_sync_order_as_booked()` reads them. A sale without them went to income whole and comes back from there, with no wait.
- A refund without lines is shared over the sale by rate and role (`pg_accounting_sync_refund_parts()`), an exchange's too.

## What was not tried live?
- No Xero or Intuit company: a sales line on a current asset or liability account, QuickBooks taking such an account as an item's IncomeAccountRef. Tests: `tests/accounting_sync_on_behalf_test.php`, books in memory.
