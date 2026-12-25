---
name: erp-settlement-change-day
description: An allocation of a closed period is never rewritten: what is taken back or added later is a row of the first open day (erp_settlements.changed_on), written by one function, netted by one reader
---

## What happens when an allocation of a closed period changes?
- The allocation stays as it was filed; the difference is a row of its own under `erp_settlements.changed_on`, dated the first open day (the decision: `workflow/decisions-made-schema-104.md`).

Related: docs/memory/erp/erp-invoice-settlement.md, docs/memory/erp/erp-period-lock.md
