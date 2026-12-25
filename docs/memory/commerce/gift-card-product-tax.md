---
name: gift-card-product-tax
description: The Taxable box of a gift card product: off on a new card (Add Product, products sheet), kept when sent, saved or duplicated, the sentence beside it, the Site health hint Taxed Gift Cards
module: gift_card_product_tax
---

## Does a new gift card product start with the Taxable box ticked?
- No. Tax is taken when the card is spent, so a taxed card is taxed twice: at its sale and again on the goods bought with it. Any other new product starts ticked, through every door (`new-product-defaults.md`). One rule: `pg_new_product_defaults()` (`includes/fn/new_product_defaults.php`).
- Owner (2026-12-24): off on a new card, with a warning (poll 471, `decisions-made-product-334.md`).

## What does the Gift Card switch do to the box in the product form?
- On a product not yet saved it unticks Taxable and gives the tick back when switched off again. A box the person sets while the switch is on is kept from then on (`pgGiftCardTax()` in `assets/js/product_builder.js`).
- On a saved product the box never moves; only the sentence shows.
- The rule runs on the switch's `click`, not its `change`: a form the browser restores on Back raises `change` alone, and a tick made on purpose would be lost.
- Shippable goes and comes back the same way: a card is sent by e-mail.
- It does so while Tax is off too, as the box starts ticked then as well.
- The sentence is the Taxable switch's help text, so the panel ties it to the box for a screen reader.

## Which other ways write a product?
- Products sheet: a new card in a file with no `taxable` column is stored untaxed, any other new product taxed; a value in the file is kept, and an empty cell is a no.
- A duplicate copies the box of its source.
- A new gift card product by a Workspace proposal starts untaxed unless the proposal says something of tax: `taxable`, a tax rate or a tax class (`ws_ps_new_taxable()`), and not shipped unless it says `shippable`; on a saved product the boxes stay as they are, and the assistant's guide says to give `taxable` false.
- `PATCH /products/{id}/sale-settings` writes `gift_card` on a saved product only, so the box stays; the route's text says it. `POST /products` has no gift card field.
- The import of another shop's files makes one untaxed unless the file itself says it is taxed (`platform/import-product-kinds.md`).
- `tests/gift_card_product_tax_test.php` turns red when one of them gains the field without asking `pg_new_product_defaults()`.

## What does Site health say?
- The tile "Taxed Gift Cards" counts the live gift card products that carry tax (Taxable on and a tax rate other than 0), names up to 20 and links each to Edit Product. No weight, no button. Nothing while the shop charges no tax or has no such product.
- The answer is cached; `pg_audit_record()` drops it when a saved product joins or leaves the list or is renamed (`pg_gift_card_taxed_changed()`), so every audited way of saving a product refreshes it.

Related: docs/memory/commerce/gift-card-overview.md, docs/memory/platform/system-status-check-rules.md
