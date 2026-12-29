---
name: product-field-row-width
description: Create/Edit Product: the fields share a row by the shared width rule of every add and edit screen (pg-measure-edit); its own styles add only the phone step for col-6 halves
---

## Why does a field of Create or Edit Product take more than its span?
- `md:col-3` and the other spans ask the window's width. The form is the left of two columns and the open Assistant column takes its share of the same window: the "Unit" list of "Content" was 58 px wide at 1440 px and "ml" read as "m"; the prices, the sizes and the quantities had the same fault (issue #23050, PR #23062).
- The steps by the width of the row and the floors of `pg-field-span-N` are the shared rule in `backend.src.css`, with its table and its reason in docs/memory/ui/look-field-row-width.md. The product screen has it by its body class `pg-measure-edit` (`product_builder.php`), as every add and edit screen has.
- `pg_pb_render_styles()` held a copy of the rule from before the shared one; it is gone. Do not write a step from 768 px up there: change the shared rule.
- `tests/product_screen_card_width_test.php` pins that the screen carries the class and that its styles hold no step but the phone one; `tests/look_field_widths_test.php` pins the steps and the floors.

## Which widths are still the product screen's own?
- Phones: the shared rule starts at 768 px. Two halves (`col-6 lg:col-3`: weight and sizes, "Content") in a row under 19.5rem stand one under the other below that, one rule in `pg_pb_render_styles()`. Without it they were halves of 147 px at 390 px.
- The table "Variants to Create" folds by its card, a container query in `pg_pb_render_styles()` (docs/memory/ui/product-variant-table-width.md).

## Why halves and not a floor in rem?
- A floor in rem was tried first: it broke a readable row of four at 1440 px into three and one. Halves keep the rows even.

Related: docs/memory/ui/look-field-row-width.md, docs/memory/ui/product-variant-table-width.md, docs/memory/ui/look-field-widths.md
