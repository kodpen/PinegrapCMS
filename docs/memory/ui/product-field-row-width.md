---
name: product-field-row-width
description: Create/Edit Product: how many fields share a row follows the width of the row by min-width steps, not only the window, so the open Assistant column cuts no chosen value
---

## Why does a field of Create or Edit Product take more than its span?
- `md:col-3` and the other spans ask the window's width. The form is the left of two columns and the open Assistant column takes its share of the same window: the "Unit" list of "Content" was 58 px wide at 1440 px and "ml" read as "m"; the prices, the sizes and the quantities had the same fault (issue #23050, PR #23062).
- `pg_pb_render_styles()` (`product_builder.php`) adds steps by the width of the row itself. The spans are unchanged where the row has room.

| Span | Half of the row under | Whole row under |
|---|---|---|
| 3 | 39rem | 19.5rem |
| 4 | 36rem | 24rem |
| 6 | (its span) | 26rem |

- A field alone in its row (`pg-field-span-N`) has the room and is only capped: its control has a floor, 10rem for 3, 11rem for 4, 12rem for 6.
- `tests/product_screen_card_width_test.php` pins the steps and the floors. A new field needs only its span class.

## How does a rule follow the row's width without a container query?
- `min-width: min(50%, (39rem - 100%) * 999)`: a percentage is of the row, so the second value is negative (no floor) from 39rem and huge under it. `max()` joins the steps.
- A floor in rem was tried first: it broke a readable row of four at 1440 px into three and one. Halves keep the rows even.
- No container query on the cards: containment can hold a maximized (fixed) text editor inside its card. This is the reason by the CSS rules, not a fault that was seen.

## Is the same cause on other panel screens?
- The spans of look A ask the window everywhere (docs/memory/ui/look-field-widths.md). The steps above are the product screen's alone.

Related: docs/memory/ui/product-variant-table-width.md, docs/memory/ui/look-field-widths.md
