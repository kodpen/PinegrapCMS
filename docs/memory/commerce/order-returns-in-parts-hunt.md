---
name: order-returns-in-parts-hunt
description: Bug hunt of a return in parts and its refund (2026-12-31): kept parts returned later, units that never left, a refund smaller than the goods; what was fixed, read clean and left
module: returns_kept_later
---

## What was read?
- `includes/fn/returns_kept_later.php`, `return_refund_unsent.php`, `return_refund_less.php`, `includes/erp/return_kept_later.php` and the places that call them: View Order, View Return, the returns part of the API, Return an Invoice.

Related: [[order-returns-set-kept-part-later]], [[order-returns-unsent-units]], [[erp-return-refund-hand-off]]
