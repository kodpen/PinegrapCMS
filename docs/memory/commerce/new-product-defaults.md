---
name: new-product-defaults
description: What a new product starts with when nobody said (tax, shipping, zones, commission): one function for the form, Import Products, the Site API, the Workspace and the other doors; where they still differ
module: new_product_defaults
---

## Is a new product taxed when nobody said?
- Yes, through every door, whether or not Tax is on in Site Settings: no tax is taken while it is off, and a product stored untaxed would stay so once it is turned on. A gift card is not taxed (`gift-card-product-tax.md`).
- `pg_new_product_defaults($gift_card)` (`includes/fn/new_product_defaults.php`) says so once. `pg_new_product_row($user_id)` is the whole starting row of the makers without a form: `POST /products` and the variant set call, a Workspace change, the shop import (what its file says goes first: `platform/import-product-kinds.md`), supplier feeds. A new door asks one of the two; `tests/new_product_defaults_test.php` names them.
- Architect (2026-12-24): products imported without a `taxable` column were stored untaxed, nothing said so, and the orders carried no VAT.
- A duplicate copies its source. An updated product keeps its values; products stored before are not changed.

## Is it shipped, and where to?
- Shippable, except a gift card, which goes by e-mail. Import Products stored it off without the column, so checkout asked for no address (architect, 2026-12-24).
- Import Products has no column for zones: a new product that is shippable gets every zone, as elsewhere (`product-shipping-zones-default.md`), and the result says how many did. Before, it was in none and held up the cart.
- A row of a donation (`selection_type`) or of a product that opens a private folder (`grant_private_access`, a download) is not shippable unless its `shippable` cell says so.

## Does it earn affiliate commission?
- Yes, by every door, a gift card too (it has no rule of its own). Owner (2026-12-24): on from the start, on the form too. Before, only Create Product started it off, against the column's 1.

## What does Import Products do with the columns?
- A column the file lacks takes the default (`pg_new_product_import_columns()`: taxable, shippable, commissionable, default_quantity 1). An empty `taxable` or `shippable` cell is a no, as 0 is.
- The result says how many were taxed that way: "… were marked Taxable, because the file has no taxable column."

## What does the form do?
- The Gift Card switch of a product not yet saved takes the ticks of Taxable and Shippable away and gives them back (`pgGiftCardTax()`). While Shipping is off in Site Settings the form draws no Shippable box and no zones.

## What is stored while Shipping is off?
- Shippable and in every zone, by the form too (`pg_new_product_unasked_shippable()`), except a gift card, a donation and a download. Nothing is shipped while it is off.
- Why: the day Shipping is turned on, a product stored as not shippable would be sold with no address asked and nobody told; a service stored as shippable asks for one address too many, which is seen at once and unticked. Before 2026-12-24 the form stored it off, the other doors on; products saved then keep it (Modify Selected changes many).

## Which two differences were left, and why?
- Enabled: on in Create Product and Import Products; off in the API, the Workspace and supplier feeds, so that a product can be looked at before it is sold.
- Selection type: quantity on the form, checkbox elsewhere: the API schema documents it, so callers count on it.

Related: docs/memory/commerce/gift-card-product-tax.md, docs/memory/commerce/cart-default-quantity.md
