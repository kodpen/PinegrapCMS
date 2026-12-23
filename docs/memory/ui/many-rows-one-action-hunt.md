---
name: many-rows-one-action-hunt
description: Bug hunt of many selected rows, one action (#18481, #18597): later rows in Select all, refused, gone and skipped rows named, the number in the question, the File Manager and Users; what is left
module: bulk_result, order_bulk
---

## What does a list say after an action on many rows?
- Three things: how many were done, how many were not, and which with the reason. One row that cannot take the action never ends the run, and "0 done" is not said as a success.
- `includes/fn/bulk_result.php`: `pg_bulk_result_names()` (ten names, "and 4 more"), `pg_bulk_result_errors()` (each refusal its own line; `mark_error()` with one key keeps only the last), `pg_bulk_result_gone_text()` (picked rows the list no longer holds), `pg_bulk_result_gone_sentence()` (the same sentence for a screen that counts them itself).
- The question before the action ends with "Rows selected: 3" (`list-table-bulk-question.md`).

## What was fixed? (#18481)
- Select all took rows made after the list was drawn: a contact that arrived meanwhile was deleted for good though the bar never counted it. See `list-table-select-all.md`.
- Orders, Delete Selected: an order somebody else had deleted ended the run with an error page, the orders before it deleted, those after it not.
- Orders, Cancel Selected and Mark Shipped Selected: skipped orders were counted but not named (`commerce/orders-list-bulk-actions.md`).
- Returns (Approve Selected), Create Labels, a pickup and Content review showed only the last of several refusals. Create Labels names the orders of each refusal (`pg_shipment_label_bulk_refusals()`).
- ERP Invoices, the e-document menu: a second press took the same first 25 rows again (`erp/erp-edoc-bulk-actions.md`).
- Contacts, products, pages, submitted forms, content review: picked rows that were gone were dropped without a word, and with all of them gone the list came back silent.
- Design files: a file already deleted was counted as deleted or changed.
- Delivery problems: closing several did not say that some were closed already.

## What do the File Manager and Users say? (#18597)
- Users: the same line as the other lists; until then a user deleted meanwhile was dropped without a word.
- File Manager, Delete: an item that no longer exists or already lies in the Recycle Bin is counted (`gone`) and told; before, the first was passed over and the second refused as "Access denied". Nothing moved is an error and the list is read again, not "0 item(s) moved".
- The answer names what went (`binned_items`); Undo restores those only, never an item somebody else binned.
- File Manager, Delete permanently inside the bin: an item already gone is told the same way (`gone`), never counted as deleted (#18757, `core/recycle-bin-stale-records.md`).

## What read clean?
- Tried: contacts held by a user or ERP account are named; a locked return, a cancelled order and an open cart are left alone; after Back the selection is empty in the bar and in the form; Cancel Selected by keyboard and at 390 px.
- Read: a selection over 10,000 rows is refused, not cut (labels 500); users the person may not delete are not in the list; Workflow tables' Data list names the tables it left; the File Manager goes on past a refused item.
- Bookings, ERP accounts and stock levels have no bulk action. Workspace tasks and support requests: no row selection was found in their scripts; not opened on the sandbox.
- 292 orders marked shipped in one request took 1.1 s, cancelled 3.3 s, without a mail server or a payment service.

## What was left?
- Whole-list selections (Select all) name no rows, so a row deleted meanwhile is only missing from the number done.
- A picked row that changed but is still in the view is acted on as it is now.
- Issue: the minimum stock list's purchase order address (#18522).
- More than 1,000 `ids[]` fields of a printed list (returns, design files, invoices): `max_input_vars`, taken by #18421.

Related: docs/memory/ui/list-table-driver.md, docs/memory/commerce/products-bulk-edit-hunt.md, docs/memory/ui/page-bulk-edit-hunt.md
