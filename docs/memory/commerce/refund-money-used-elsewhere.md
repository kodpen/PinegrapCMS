---
name: refund-money-used-elsewhere
description: A refund of an order's money that already stands on another ERP invoice asks first; panel question, API 409, which doors ask and which only tell
---

## Can the money of an order be refunded while it already pays another invoice?
- Only after a second confirmation. A return leaves money on its invoice, "Free … from this invoice" makes it unallocated and it can be put on a later invoice (`erp/erp-free-over-allocated.md`); the refund's own limits (paid less refunded) know nothing of that.
- Architect (2026-12-24): one rule for the panel and the API: without the confirmation nothing moves, and the invoice and the amount that stands there are named.
- Only the part that stands elsewhere counts: 100 paid, 40 freed and put on another invoice, a refund of 60 asks nothing.
