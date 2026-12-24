---
name: new-product-defaults
description: What a new product starts with when nobody said (taxable, shippable, quantity): one function for the form, Import Products, the Site API, the Workspace and the other doors; where they still differ
module: new_product_defaults
---

## Is a new product taxed when nobody said?
- Yes, through every door, whether or not Tax is on in Site Settings: no tax is taken while it is off, and a product stored untaxed would stay so once it is turned on. A gift card is not taxed (`gift-card-product-tax.md`).
- `pg_new_product_defaults($gift_card)` (`includes/fn/new_product_defaults.php`) says so once. `pg_new_product_row($user_id)` is the whole starting row of the makers without a form: `POST /products` and the variant set call, a Workspace change, the shop import, supplier feeds. A new door asks one of the two; `tests/new_product_defaults_test.php` names them.
- Architect (2026-12-24): products imported without a `taxable` column were stored untaxed, nothing said so, and the orders carried no VAT.
- A duplicate copies its source. An updated product keeps its value; products stored before are not changed.

## What does Import Products do?
- No `taxable` column: a new product is taxed, and the result says how many ("… were marked Taxable, because the file has no taxable column."). A column that is there with an empty cell is a no, as 0 is.
- No `default_quantity` column: 1 is stored, as elsewhere (`pg_new_product_import_columns()`).

## Where do the doors still differ?
- Enabled, on purpose: on in Create Product and Import Products; off in the API, the Workspace and supplier feeds, so that it can be looked at first.
- Shippable: the form ticks it while Shipping is on; Import Products without the column stores it off, the others on. Import Products gives a new product no shipping zone, the others every zone (`product-shipping-zones-default.md`).
- Commissionable: off on the form, the column's 1 elsewhere. Selection type: quantity on the form, checkbox elsewhere (the API schema says so).

Related: docs/memory/commerce/gift-card-product-tax.md, docs/memory/commerce/cart-default-quantity.md
