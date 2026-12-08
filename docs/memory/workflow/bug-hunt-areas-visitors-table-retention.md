---
name: bug-hunt-areas-visitors-table-retention
description: The bug hunt of the visitors table retention (2026-12-08): which rows and tables visitor_retention.php removes and which never; what it fixed and what read clean
module: visitor_retention
---

## What was hunted?
- `includes/fn/visitor_retention.php`: the removal's bounds, the summary it waits for, the backfill ceiling, the move to InnoDB and the rebuild, which drop or replace whole tables.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/visitors/visitor-retention-bounds.md
