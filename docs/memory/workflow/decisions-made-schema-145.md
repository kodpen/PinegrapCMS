---
name: decisions-made-schema-145
description: Decisions made, schema part 145 (2026-12-30, owner poll 13562): an invoice line names the order it came from, for one invoice over several orders (#20545)
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-144.md`.

## Does an invoice line name its order? (owner, 2026-12-30, poll 13562)
- Before: an invoice named one order on its header (`erp_invoices.order_id`) and an order named its invoice (`orders.erp_invoice_id`); a line named none. One invoice could not stand for several orders (#20545).
- How it came up: his word of the same evening brought #20545 into 2026.11.0 (`decisions-made-product-484.md`); the plan needed to know which line belongs to which order, for the print, a return, the stock and the profit, and after a cancel has freed the orders.
- The ways offered: the column (recommended); #20545 waits and the schema stays.
- Owner: "Eklensin".
- Decided: `erp_invoice_items.order_id` (INT UNSIGNED NOT NULL DEFAULT 0) with `KEY idx_order (order_id)`, a new step of 2026.11.0 with the idempotent helpers; no existing step is touched (`decisions-made-product-479.md`). Plan `plans/one-invoice-several-orders.md`, step OI1.
- Weighed and left (architect): a table joining invoices and orders. It would not say which line is whose.
- Running sites: existing lines keep 0 and are read through the invoice's header, as before.

Related: docs/memory/workflow/decisions-made-schema-144.md, docs/memory/workflow/decisions-made-product-415.md
