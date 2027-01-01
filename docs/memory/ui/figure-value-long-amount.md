---
name: figure-value-long-amount
description: A figure card's long amount on a phone (Orders' figure strip, the Order Report): the value takes a smaller size where it does not fit its box, a short one keeps its size (#19371)
---

## What happens to an amount that is wider than its figure card?
- `.pg-figure-value` and `.pg-report-fig-value` keep one size; a value wider than its box is drawn smaller until the whole amount fits. A money figure is never cut with an ellipsis: a phone has no hover that could show the rest.
- Symptom before: at 390 px a total of eight digits ("$61.716.796,36") needed 157 px of 153 in Orders and read "$61.716.796,…"; in the Order Report 152 px of 144.

## How is the size found, and what may a script that draws figures not forget?
- `pgFitFigures(scope)` in `backend.src.js` (on load, after the fonts, and for injected markup); it measures the value against its room, so a short figure keeps the stylesheet's size. Never below 12 px (`FIGURE_LEAST`). The line keeps its height, so the cards of a row stay level; a `<small>` unit shrinks with its figure.
- It watches the size of the value's parent, not of the value: in a flex row a value is only as wide as its text and would never report that room was won.
- A script that writes figure cards itself calls `window.pgFitFigures(<its box>)` after drawing, as `figures()` in `pg_report_view.js` and a product's Performance card (`product_insights.js`, #24235: "₺9.072.000.…" before) do.
- Not CSS: a container query knows the box, not the length of the text. Test: `tests/figure_value_fit_test.php`.

Related: docs/memory/ui/look-figure-cards.md, docs/memory/commerce/orders-list-figure-strip.md
