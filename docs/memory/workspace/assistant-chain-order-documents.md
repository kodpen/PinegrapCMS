---
name: assistant-chain-order-documents
description: An order's documents proposed by an assistant (order actions invoice, edocument, waybill, unbill, return_inv): rights, what each runs, what is refused, found documents, lifts, what the card says
---

## Which actions are there, and what does each run?
- Kind `order` of `ws_change_types()`; code in `includes/workspace/change_order_documents.php`. Every one runs `erp_order_flow_run()`, the function of the order screen's own buttons, and only while the screen would offer it.
- `invoice`: the order's sales invoice, numbered at once. `edocument`: that invoice sent as e-Invoice or e-Archive, or a draft at the provider handed to the tax office. `waybill`: the paper delivery note, for one address (`address_id`) where the order has several.
- `unbill`: cancels the invoice of a cancelled order. `return_inv`: a return invoice for everything still left on the invoice, when the order is cancelled and its invoice can no longer be cancelled, or when all of it was refunded.
