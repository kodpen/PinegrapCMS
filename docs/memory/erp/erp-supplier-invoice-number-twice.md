---
name: erp-supplier-invoice-number-twice
description: A purchase invoice whose supplier's number another invoice of the same account carries (#20440): the warning after Save Draft and Issue the Invoice, why it refuses nothing, where it is not said
---

## What does the screen say?
- After "Save Draft" and after "Issue the Invoice", on the new invoice and on a draft: the supplier's number is on another invoice of this account too, with that document as a link (`erp_supplier_invoice_twice_warning()`, `includes/erp/invoice_manual.php`). An issued one is named before a draft; a cancelled one does not count, nor does a return.
- Before, the same paper typed by two people was owed, and paid, twice, and nothing said so.

## Why is it no refusal?
- A supplier may begin its numbers anew each year, and a small one may write "1" on every bill. The person looks and decides; an invoice issued by mistake is cancelled.

## How does it stand to the incoming e-invoices?
- The same account and number find the invoice typed by hand that an incoming document is linked to (`erp_edoc_inbox_proposal()`, `erp-edoc-incoming-invoices.md`).

## Where is it not said?
- The API and the change card of the Workspace save without a word about it.

Test: `tests/erp_building_site_test.php`.

Related: docs/memory/erp/erp-supplier-invoice-wrong-after-payment.md, docs/memory/erp/erp-goods-bought-in-parts-hunt.md
