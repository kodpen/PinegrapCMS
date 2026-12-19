---
name: erp-api-documents-hunt
description: Bug hunt of ERP invoices and quotes through the site API (2026-12-19): dry runs that answered 200 where the call is refused, a lost race answered 422; what read clean, what was left
---

## Which area was hunted?
- `includes/erp/api_documents.php`: invoice drafts (create, update, delete), issue, cancel, return, e-mail, the invoice from an order, repeating invoices and their stop, quotes (create, update, status, invoice, e-mail), against the functions their screens call. Tests: `tests/erp_api_documents_hunt_test.php`.

## What did the hunt fix?
- A dry run answered 200 and the real call 422 where only the write checked: a due date before the invoice date and a total too large in the home currency (draft and quote, create and update); a direction changed on a draft opened from a delivery note or made from a purchase order or late fee (update); at issue a draft saved before the due date was checked, a delivery note's draft as a purchase, a currency taken off the ERP's list, no invoice series, a rate whose total does not convert.
- The order's invoice (and a delivery note's, through `erp_api_order_invoice_check()`): an order charged in another currency without its rate, or too large at its rate, is now refused on the rehearsal too.
- Quote to invoice: the draft the quote becomes is built by `erp_quote_invoice_data()` (shared with `erp_quote_to_invoice()`) and checked with `erp_api_document_check()` before the stop, so a quote in a currency taken off the list no longer rehearses 200.
- `erp_api_document_total_refusal()`: the shared pure check of due date and home-currency total.
- Two calls at once: the loser of the row's lock answered 422 with the writer's message. Issue, cancel, draft update and delete, the order's invoice and the quote's conversion read the row again and answer the documented 409 (`invoice_not_draft`, `invoice_cancelled`, `order_already_invoiced`, `quote_not_invoiceable`: `erp-api-quote-invoice-race`).
- A draft deleted meanwhile read back as an empty status, so issue answered 409; `erp_api_invoice_status_now()` now answers the 404 of an unknown invoice (issue, cancel, update, delete). E-mail has no such race.
- Quote to invoice takes no lines: a stored line refused answers 422 on `id`, not `lines[n].<field>`, its message "The quote cannot become an invoice. On the quote: Line 2 …" (`erp_api_document_line_message()`).
- The return route's description named the line field `lines[].id`; it is `lines[].line_id`.

## What was read clean?
- Every route asks `erp:write`, exists only while the ERP is on; `erp_owner_scopes()` cuts the read-only accountant's writes.
- Issue: number taken only inside `erp_invoice_issue()` under the row lock after every refusal; period lock, passive account, e-document buyer card, second tax on an e-document sale and credit limit all asked before the stop.
- Cancel: draft and cancelled answered 409, period lock by the invoice's own date, money allocated, a return standing, a document the provider holds (409 `invoice_at_provider`) — as the invoice screen.
- Return: lines named twice, a line not on the invoice, zero or negative quantities, more than is left (`erp_return_build()`), a date before the invoice and a locked date, all before the stop.
- Lines: `unit_price` integer minor units with no separator, rates 0–100, a second tax refused when the store names none, a missing product 422, the line cap in `erp_manual_lines_build()`; a purchase order line key named on two lines is a split line, not a fault.
- Repeating invoices (cancelled, draft, purchase, order invoices, a billed first date) and the stop; quote status moves and e-mail.

## What was left?
- A line sent with no description, quantity 0, price 0 and no product is dropped as an empty row, as the screen drops one; the answer shows the lines kept.
- A purchase invoice line's `purchase_order_line` key is not checked against the order's keys; the screen's hidden field is not either.

Related: workflow/bug-hunt.md, erp/erp-manual-invoice-issue-checks.md, api/api-dry-run.md
