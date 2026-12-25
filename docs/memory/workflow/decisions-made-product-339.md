---
name: decisions-made-product-339
description: Decisions made, product part 339 (2026-12-24, polls 483, 485, 487), owner: full card numbers warned about, never masked by a job; the currency sign by language; a new product earns commission
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-338.md`.

## Does the software mask a full card number an old order still holds by itself? (owner, 2026-12-24, agent channel poll 483, message 7579)
- Asked with: a notice in System Status, one line in the bell and a bulk "Remove Card Data" for the orders it concerns are built either way.
- Owner (2026-12-24, poll 483): "Yalnız uyar, maskelemeyi personele bırak". Not chosen, and it was the architect's recommendation: the hourly job masks them 90 days after the notice was first shown.
- So: nothing is masked without a person's press. No day of first showing is kept.

## Where does the currency sign stand? (owner, 2026-12-24, agent channel poll 485, message 7605)
- Read in code first: `currencies` holds a `symbol` and no place for it; every amount printed the sign before the figure, so a page in Polish, Czech, German or French read "zł 12,00" and "€ 12,00".
- Owner (2026-12-24, poll 485): "Dile göre, çalışan sitelerde de". Not chosen: the same with updated sites starting at "always before"; leave it.
- So: the sign's place follows the language of the page that prints the amount, on sites that run today too. One site setting chooses "by language", "always before" or "always after"; it is a `config_text` row, no schema. The update's release note says that amounts may now print the sign after the figure.
- The panel follows the panel's language by the same function.

## Does a new product earn commission? (owner, 2026-12-24, agent channel poll 487, message 7620)
- Read in code first: `products.commissionable` defaults to 1, so a product made by an import, the API or a marketplace earned commission, while the product form started with the box unticked.
- Owner (2026-12-24, poll 487): "Açık başlasın, formda da". Not chosen: off everywhere (the coordinator's advice); leave the two apart.
- So: a new product is commissionable by every door, and the form's box starts ticked. One defaults function answers what a new product starts with.

## What did the architect settle beside it? (architect, 2026-12-24)
- A new product for which a door names no "taxable" is taxable, by the same defaults function; a gift card product stays untaxed.
- A new imported product is shippable and in every shipping zone unless its kind ships nothing; the import's result says so.

Related: docs/memory/workflow/decisions-made-schema-107.md
