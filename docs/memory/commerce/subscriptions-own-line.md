---
name: subscriptions-own-line
description: The columns subscriptions.quantity and subscriptions.line_answers: room for a subscription's own quantity and form answers, NULL for the first order's line; what a writer must keep to
---

## What are the two columns for?
- A subscription is renewed by the line of its first order. `subscriptions.quantity` and `subscriptions.line_answers` (JSON) are its own line once it is changed, with `product_id`, there already. Schema decision: `workflow/decisions-made-schema-136.md`.
- NULL is no change: the first order's line holds. `[]` in `line_answers` is no answer at all. The migration step fills no row.
- They have no reader and no writer yet. Whoever writes them first adds the reader the renewal, the price notice and the names ask, the erasure and export of `line_answers`, which holds the person's own words. Until then nothing a person or a caller sees names them (`release/columns-ahead-of-their-readers.md`).

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/plans/subscription-skip-change.md
