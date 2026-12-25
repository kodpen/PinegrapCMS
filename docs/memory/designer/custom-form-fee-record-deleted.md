---
name: custom-form-fee-record-deleted
description: Deleting a submitted form whose fee order is unpaid: the order is cancelled with it through the one cancel path; a paid order or one under payment stays
module: form_payments
---

## What happens to the fee order when its record is deleted?
- An unpaid fee order (`forms.order_id`) is cancelled with the record through `process_order_cancellation()`, with a reason that names the record's reference code. A paid or partly paid one, or one whose payment is on its way, is not touched.

Related: docs/memory/designer/custom-form-payment.md, docs/memory/designer/custom-form-fee-ended.md, docs/memory/data/submitted-form-delete-thread.md, docs/memory/commerce/order-cancellation-flow.md
