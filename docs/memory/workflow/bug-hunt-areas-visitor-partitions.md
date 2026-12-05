---
name: bug-hunt-areas-visitor-partitions
description: The bug hunt of the visitors table's monthly partitions (2026-12-05): month bounds and names, the plan, the SQL, the layout read back, month and year turns, servers without partitioning
module: visitor_partitions
---

## What was hunted?
- `includes/fn/visitor_partitions.php` and its callers: the cleanup's month drop, the daily job's month opening, the 2026.4.10 split, the Visitor records card text.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/visitors/visitor-monthly-partitions.md
