---
name: product-variant-table-width
description: When do the rows of "Variants to Create" on Create Product become blocks? By the width of the card (container query), not of the window, so the open Assistant column folds them too
---

## When do the rows of "Variants to Create" become blocks?
- When the card has no room for the six columns, whatever the window's width: the table's wrapper is a query container and the styles of `pg_pb_render_styles()` (`product_builder.php`) choose the layout. Neither the table's markup nor `variantRow()`, `cellLabel()` and `advancedRow()` (`product_builder.js`) carry a window class (`lg:`, `sm:`).
- Why: with the Assistant column open a 1440 px window leaves the form column about half of it. The rows, laid out by the window, stayed a table, ran out of the card and went on under the preview column (issue #19382).
