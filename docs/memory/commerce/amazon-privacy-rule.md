---
name: amazon-privacy-rule
description: Privacy centre rule "Amazon orders" (AZ7): Amazon's 30-day clause, no stored delivery day for Amazon orders, the Orders rule's skips that would hold them; waits on the architect
module: privacy_retention
---

## What does Amazon's policy say?
- Data Protection Policy 2.1 (read again 2026-12-01, sellercentral.amazon.com/mws/static/policy?documentType=DPP): PII kept no longer than 30 days after order delivery, and only to fulfil the order, remit taxes, produce invoices and legal documents, or meet the law; longer only where the law requires it.
- The policy says nothing of cancelled orders. Invoices and ERP records stay by the Privacy centre's own rule (`core/privacy-centre-decisions.md`), which fits the policy's tax and legal exception.

## Is the day of delivery stored for an Amazon order?
- Not by the import. `mp_amazon_order_stage()` (`includes/api/outbound/connectors/amazon.php`) gives cancelled, shipped or open: searchOrders' `fulfillmentStatus` has no delivered value, so `mp_order_mark_dates()` never stamps `ship_tos.delivery_date` or a parcel's `delivered_at` for Amazon (`amazon-orders.md`).
- A delivery is stored only when the shop's own carrier tracking reports it, or someone enters the delivery date on the order (`shipment-write-path.md`). An order shipped with a carrier the site does not track has no delivery day, only its ship day (parcel `shipped_at`, `ship_tos.ship_date`).

## Why would the Orders rule's skips hold an Amazon order?
- `pg_privacy_rule_one()` asks the person's facts (`core/privacy-retention-rules.md`): an order complete or exported within 60 days (`open_order_days`) is open, so an Amazon order delivered on day 5 is held until day 60, and an older one is held while the same buyer has a newer order.
- "Records with money still owed (open order or return)" are never removed by a rule (`core/privacy-centre-decisions.md`); what "open" means for an order whose money Amazon took is the architect's to say.

## Where does it stand?
- The rule is not built. The plan's part (`plans/sales-channels-global-amazon.md`) says AZ7 stops and asks if the rule needs a stored day of delivery; the question (delivery day and skips) is in the step's PR.
