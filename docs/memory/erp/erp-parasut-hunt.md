---
name: erp-parasut-hunt
description: Bug hunt of the Paraşüt integration (2026-12-17): the ERP driver and the legacy order path; the cancel 404 fix, the E-Shipment issue, what read clean
module: parasut
---

## What was fixed?
- ERP invoice › Cancel the Document with a Paraşüt record: `erp_edoc_parasut_cancel_invoice()` took any 404 on `GET sales_invoices/{id}` as a deleted record, cleared the `parasut_*` ids and cancelled the ERP invoice. A 404 that names no record (`No route matches.`, a proxy's page) said nothing about it, so an e-Arşiv GİB holds could lose its ERP invoice without being cancelled there.
- Now only `erp_edoc_parasut_invoice_gone()` (title `Record was not found`, detail `SalesInvoice-<id>`) reads as deleted, as the status question already did; any other 404 refuses with Paraşüt's words and changes nothing.
- A switched company's record 404 still reads as deleted there (open, erp-parasut-sent-cancel.md).
- Test: `tests/erp_edoc_parasut_test.php` `..._cancel_invoice_reads_only_the_record_404`.

## What was left as an issue?
- #16005: View Order › E-Shipment whose `POST shipment_documents` got no answer (timeout, 5xx) keeps nothing on the order, so the next press writes a second waybill and counts the stock out twice. Create Invoice has the unsure mark `?` and a search; E-Shipment has neither.

## What read clean?
- Press lock per order; Create Invoice's unsure mark and search (`parasut_order_invoice_find()`); kept-id reads (`parasut_stored_record_state()`), the stale-id resend.
- Token: cache, renewal lock, `invalid_grant` re-read, the 401 forget-and-renew once (`parasut_request_renewing()`).
- Buyer cards: number filter re-checked by digits, archived skipped, final consumer matched by name and e-mail; fill only empty fields.
- Product card: `list_price` from minor units with `round()`, unknown currency sends no price; stock seeding skipped once the card has movements.
- Inbox: every Paraşüt value escaped (`h()`, `textContent`), totals in kurus with `round()`; dates checked before the filter.
- `parasut_connect.php`: JSON token check, manager gate, the same as the Connections card's Accounting gate (`pg_settings_may_open()`).
- Export for Paraşüt: token-checked, only `complete`/`exported` orders.
