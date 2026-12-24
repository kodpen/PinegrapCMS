---
name: workflow-tables-type-change-widgets
description: A Data table column's type change carries the Filter of the Data widgets that read the column, in the same transaction, and refuses one that does not convert (wtable_retype_widgets.php)
---

## What happens to a Data widget's Filter when a column changes its type?
- Before, a Filter "Rate is at least 500" stayed `500` when Rate turned from Number into Money, and the page read it as 5.00 (issue #18899).
- `ws_wtable_column_retype()` converts it with the cells, as it does what flows typed (`workflow-tables-type-change-flows.md`).

Related: docs/memory/workspace/workflow-tables-type-change-flows.md, docs/memory/designer/data-view-widget.md
