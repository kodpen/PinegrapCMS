---
name: product-field-row-width
description: Create/Edit Product: the fields share a row by the shared width rule of every add and edit screen (pg-measure-edit); the page's own styles hold no copy of it
---

## Why does a field of Create or Edit Product take more than its span?
- `md:col-3` and the other spans ask the window's width. The form is the left of two columns and the open Assistant column takes its share of the same window: the "Unit" list of "Content" was 58 px wide at 1440 px and "ml" read as "m"; the prices, the sizes and the quantities had the same fault (issue #23050, PR #23062).
- The steps by the width of the row and the floors of `pg-field-span-N` are the shared rule in `backend.src.css`, with its table and its reason in docs/memory/ui/look-field-row-width.md. The product screen has it by its body class `pg-measure-edit` (`product_builder.php`), as every add and edit screen has.
- `pg_pb_render_styles()` held a copy of the rule from before the shared one; it is gone. Do not write a width step there: change the shared rule.
- `tests/product_screen_card_width_test.php` pins that the screen carries the class and that its styles hold no step of their own; `tests/look_field_widths_test.php` pins the steps and the floors.

## Which widths are still the product screen's own?
- The table "Variants to Create" folds by its card, a container query in `pg_pb_render_styles()` (docs/memory/ui/product-variant-table-width.md).

## Why halves and not a floor in rem?
- A floor in rem was tried first: it broke a readable row of four at 1440 px into three and one. Halves keep the rows even.

Related: docs/memory/ui/look-field-row-width.md, docs/memory/ui/product-variant-table-width.md, docs/memory/ui/look-field-widths.md
