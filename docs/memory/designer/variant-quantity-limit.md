---
name: variant-quantity-limit
description: Designed product page of a variant set: the quantity box takes the limit of the variant picked (quantity_max in the payload, _civ_quantity_limit()), a typed quantity above it is lowered
module: widgets_catalog
---

## How many of a variant does the quantity box let through?
- The widget's own maximum (`quantity_max` in its settings) when set; else the stock of a product that tracks stock and takes no back orders; else no limit. Never under the widget's minimum. A sold-out variant has no limit: its Add to Cart button is off instead.
- `_civ_quantity_limit()` (`includes/fn/widgets_catalog.php`, pure, 0 = no limit) works it out for the first draw and for each variant's `quantity_max` in the page's data.

## What happens when another variant is picked?
- `applyVariant()` in `assets/js/pg_civ_variants.js` sets `max` on every quantity box of the form, or removes it for 0, and lowers a typed quantity above it. A lowered quantity is not raised again when the visitor picks the first variant back.
- Before (#18847), `max` stayed that of the variant the page was drawn with: one left in stock there kept two of a well-stocked variant out of the cart, and the other way round the box let through more than there was.
- A page cached with data that has no `quantity_max` leaves the box as it was drawn.

## Does the classic product page have the same limit?
- No: its quantity box takes up to 999999999 for every variant and the cart's stock check answers.

Tests: `tests/civ_quantity_limit_test.php`, `tests/civ_variants_text_test.php`.

Related: docs/memory/designer/variant-switch-page-parity.md, docs/memory/commerce/variant-set-changed-after-sale-hunt.md
