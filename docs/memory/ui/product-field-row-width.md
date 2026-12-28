---
name: product-field-row-width
description: Create/Edit Product: small fields side by side (the "Content" amount and its Unit) share a line by the width of their own row, not of the window, so the open Assistant column cuts no chosen value
---

## Why do the amount and the "Unit" of "Content" not use `md:col-3`?
- A `md:` column asks the window's width. The form is the left of two columns and the open Assistant column takes its share of the same window: a quarter of the row was 58 px at 1440 px and "ml" read as "m" (issue #23050).
- The two stand in `.pg-pb-adv-grid` (`pg_pb_render_styles()`): as many fields a line as fit at 11rem each, one a line below that.

Related: docs/memory/ui/product-variant-table-width.md, docs/memory/ui/look-field-widths.md
