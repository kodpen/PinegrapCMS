---
name: decisions-made-product-293
description: Decisions made, product part 293 (2026-12-23, owner poll 369): a move of the base currency converts prices and the amounts in settings at the same rate; what is left as it is
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-292.md`.

## Does a move of the base currency convert prices and the amounts in settings? (owner, 2026-12-23, agent channel poll 369, message 5579)
- Asked after the count (#18340, `base-currency-amounts.md` in `commerce/`): 43 places hold an amount in the catalogue and the settings. Poll 367 (`decisions-made-product-290.md`) had settled orders and balances only.
- Before (tried on a sandbox, USD to EUR): none was converted, and a product of 24.00 USD sold for 24.00 EUR. Only the products of a supplier feed in another currency were priced again by themselves, so the catalogue was mixed.
- Owner (2026-12-23): "Aynı kurla çevrilsin". Not chosen: left as typed and said on the save; a second question on the save.
- The move converts them at the rate it uses for orders and balances: at 50 TRY a product of 1,000 TRY becomes 20.00 EUR.
- An amount that is not zero never becomes zero: zero often means "no limit" or "free".
- What carries its own currency is not touched (market prices, a supplier's figures).
- Price endings are not tidied (19.87 stays); the shop does that by hand.
- Amounts the move cannot find (numbers in flow conditions, the texts of pages and e-mails) are named as "to look at by hand" when it ends, and on the question's screen before the answer.

## Which amounts, and by which rule? (architect, 2026-12-23)
- The catalogue: `commerce/base-currency-move-catalogue.md`. Settings, the rate history and stored sums: `commerce/base-currency-move-settings.md`.
- The job and the rounding of every part: `commerce/base-currency-move-rules.md`. Plan: `plans/base-currency-move.md`.

Related: docs/memory/workflow/decisions-made-product-290.md, docs/memory/commerce/base-currency-move-catalogue.md, docs/memory/commerce/base-currency-move-settings.md, docs/memory/plans/base-currency-move.md
