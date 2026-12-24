---
name: erp-quote-changed-trail
description: A saved change of a sales quote stands in its Audit trail as "Quote changed" with the total before it (erp.quote.changed, #19004); what each other way leaves there
---

## Which line does a changed sales quote leave in its Audit trail?
- `erp_quote_save()` announces `erp.quote.changed` inside the save's transaction, so a save that rolls back leaves no line and no webhook. Before, only `erp.quote.created` was announced: the trail opened from the quote's menu went from "Quote written" at one total to "Quote accepted" at another (#19004). The screen's own log line names no record, so `erp_audit.php?type=quote&id=…` lists it only beside an event of the same request: one entry of the trail holds both.
- The event carries `previous_grand_total` and `previous_currency` beside the quote's usual keys. When either differs, `erp_audit_event_text()` says "Quote changed, total was …" and the line's amount is the new total; otherwise "Quote changed". The CSV export reads the same text.
- `erp.purchase_order.changed` carries the new total only: its old total is on the line before.

## What about a save that changes nothing?
- It is announced too, as a purchase order's save is: the writer compares nothing.

## What does each other way leave?
- The API's `PATCH /erp/quotes/{id}` saves through `erp_quote_save()`: one line, with the application's name.
- A Workspace change card and an assistant's proposal only write a new quote ("Quote written") or invoice one ("Quote turned into an invoice draft"); none changes a stored quote.
- A status move, a signature and the guest link's acceptance have their own events and never pass the save.
- The storefront's cart quote (`cart_quotes`) is another record with its own `cart_quote.*` events; it is not in the ERP trail.

Related: docs/memory/erp/erp-audit-trail.md, docs/memory/erp/erp-quotes.md
