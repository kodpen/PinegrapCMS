---
name: order-returns-refund-who-issues
description: Who goes on from a refund to the ERP return invoice: only who may write in the ERP; the read-only accountant reads that an ERP user must issue it and stays on the order or the return
---

## Who is sent on to the return invoice after a refund?
- Who may save it: `pg_return_erp_hand_off($user)` is the ERP on, and role < 3 or `manage_erp` without `manage_erp_readonly`, as `validate_erp_access()` lets a form through.
