---
name: product-variant-table-width
description: When do the rows of "Variants to Create" on Create Product become blocks? By the width of the card (container query), not of the window, so the open Assistant column folds them too
---

## When do the rows of "Variants to Create" become blocks?
- When the card has no room for the six columns, whatever the window's width: `#pg_pb_matrix_wrapper` is a query container (`pgpbvariants`) and the styles of `pg_pb_render_styles()` (`product_builder.php`) choose the layout. Neither the table's markup nor `variantRow()`, `cellLabel()` and `advancedRow()` (`product_builder.js`) carry a window class (`lg:`, `sm:`); `tests/product_screen_card_width_test.php` holds that.
- From 56rem the rows are a table with its header; under it each row is a block with labelled fields, two a line from 26rem, one below. A browser without container queries asks the window instead (`@supports not`, table from 1024 px).
- So a 1440 px window shows blocks even without the Assistant: its card is 645 px wide, where the SKU box of a table row had 62 px.
- Why: with the Assistant column open a 1440 px window leaves the form column about half of it. The rows, laid out by the window, stayed a table, ran out of the card and went on under the preview column (issue #19382).

## How are a row's Advanced Settings laid out?
- `.pg-pb-adv-grid`: as many fields a line as fit at 11rem, their boxes on one line when a long label wraps.

## Why does the box under "Taxable" stand .5rem lower?
- A box a switch opens stands in the page's flow and its arrow reaches .5rem above it. Without that margin the arrow covered the label's letters (issue #19279). One rule in `pg_pb_render_styles()` gives it to every such box of the screen.

Related: docs/memory/ui/product-field-row-width.md, docs/memory/ui/dashboard-v2-width.md
