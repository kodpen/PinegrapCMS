---
name: figure-value-long-amount
description: A figure card's long amount on a phone (Orders' figure strip, the Order Report): the value takes a smaller size where it does not fit its box, a short one keeps its size (#19371)
---

## What happens to an amount that is wider than its figure card?
- `.pg-figure-value` and `.pg-report-fig-value` keep one size; a value wider than its box is drawn smaller until the whole amount fits. A money figure is never cut with an ellipsis: a phone has no hover that could show the rest.
- Symptom before: at 390 px a total of eight digits ("$61.716.796,36") needed 157 px of 153 in Orders and read "$61.716.796,…"; in the Order Report 152 px of 144.

Related: docs/memory/ui/look-figure-cards.md, docs/memory/commerce/orders-list-figure-strip.md
