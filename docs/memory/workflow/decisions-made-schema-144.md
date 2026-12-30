---
name: decisions-made-schema-144
description: Decisions made, schema part 144 (2026-12-30, owner poll 13533): the column that keeps an order's return period enters 2026.11.0, as a new step of the open version
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-143.md`.

## Which version takes the order's own return period? (owner, 2026-12-30, poll 13533)
- Before: part 141 (2026-12-28) put the column into the version after 2026.11.0. The code was written the same week (#23721) and waited as a draft for that version.
- How it came up: the same evening he had said that the cut waits for his word and that what is to be put right is put right at once; a finished PR kept for a later version no longer fitted.
- The ways offered: this version (recommended); the next version, the PR waiting as a draft.
- Owner: "Bu sürüme girsin".
- Decided: `orders.return_period_days` (SMALLINT UNSIGNED NULL DEFAULT NULL) is added by a new step of 2026.11.0 with `install_add_column()`. No existing step is moved, joined or renumbered (`decisions-made-product-479.md`) and no version row is added.
- Running sites: an order placed before the step gets no value and reads the setting as before.

Related: docs/memory/workflow/decisions-made-schema-141.md, docs/memory/commerce/shop-return-period.md
