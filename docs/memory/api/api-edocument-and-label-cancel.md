---
name: api-edocument-and-label-cancel
description: Sending an invoice to the e-document provider, reading and refreshing its state, and cancelling a shipping label over the Site API and MCP: the panel's own functions, the codes, an unclear answer
module: shipment_labels
---

## Which routes do what the panel's buttons do?
- `POST /erp/invoices/{id}/edocument` (`erp.invoices.edocument.send`, `erp:write`): `erp_edoc_invoice_send()`, the invoice screen's Send button. A draft the provider already holds is handed to the tax authority only with `hand_over` true (`erp_edoc_invoice_submit()`), so a repeated call never makes a draft official by itself.
- `GET /erp/invoices/{id}/edocument` (`erp:read`): the stored state, no call to the provider. `POST /erp/invoices/{id}/edocument/refresh` (`erp:write`): Ask After the Status, `erp_edoc_invoice_poll()`.
- `POST /orders/{id}/shipments/labels/{label_id}/cancel` (`orders.labels.cancel`, `orders:write`): `pg_shipment_label_cancel()`, the label's Cancel button. The label must belong to the order in the path.

## What is said when the provider or carrier gives no clear answer?
- The driver marks its answer `unclear` (no answer, a 5xx, a success that names no record); the service hands the mark on and the route answers 409 `edocument_unclear` or `label_cancel_unclear`. It never says the work was done: the person looks at the service's own screen first.
