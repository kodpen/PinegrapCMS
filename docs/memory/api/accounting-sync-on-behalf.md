---
name: accounting-sync-on-behalf
description: Accounting sync: the account for lines marked "Paid on the customer's behalf" (fifth role, on_behalf), which documents wait for it, returns and refunds, Xero and QuickBooks (#22491)
module: accounting_sync_xero, accounting_sync_quickbooks
---

## Which account takes a line paid on the customer's behalf?
- Architect (2026-12-28, agent channel message 11578): one more role on the Connections page, as the Gift cards account (`accounting-sync-gift-cards.md`). Only a document with such a line waits while it is not chosen, named with its reason; everything else is sent as before. Booking it as income first is ruled out by "kept apart from sales" (`workflow/decisions-made-schema-116.md`, poll 518).
