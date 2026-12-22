---
name: design-template-bundles
description: A bundle in a design template's catalog key: contents by SKU, own price, sum or sum less a discount, made after every product, left alone when found, which contents make none
---

## How does a template bring a bundle?
- A product of a `catalog` group carries `'bundle' => array('items' => array('SKU-A' => 1, 'SKU-B' => 2), 'pricing' => 'sum', 'discount' => 15)`: the contents by SKU and quantity, as the Bundle card of Edit Product stores them.
- `'pricing'`: `'fixed'` (also when left out) sells at the product's own `'price'`; `'sum'` at the contents' sum, less `'discount'` percent (12.5 is taken) when given. A summed price is worked out before the product is written, so its price history does not start at 0.
- The other keys work as on any product (`title`, `image`, `featured`, `'shippable' => false`). The site gets it with `_pg_tpl_bundle()` and `_pg_tpl_catalog()` in `includes/fn/designer.php`, through `pg_bundle_items_refusal()`, `pg_bundle_items_save()` and `pg_bundle_refresh()`.

## When is it made?
- After every other product and fee of the catalog, so the contents may stand after the bundle in the key; it keeps its place in the group.
- With its group only, as every template product: a group already on the site is left as it is, so a bundle added to a template later is not made where its group stands.
- A product of that SKU already on the site is placed in the new group and not written: a bundle whose price or contents the site's people changed stays theirs.

## When is no bundle made?
- One of the contents is a SKU not on the site, a quantity below 1, or a product `pg_bundle_component_problem()` refuses: a bundle, a subscription, a gift card, a donation, a product that grants private access, one in the Recycle Bin. Before the bundle tables exist (`pg_bundles_ready()`) none is made either.
- Then the product itself is not made, no text says so, and the rest of the catalog is.
- Online Courses' courses each grant a private folder (`private_folder`), so a bundle of them is refused.

## Tested?
- `tests/design_template_bundle_test.php`, on a stand-in for the database. Tried on a sandbox to the order screen, in English and Turkish.

Related: docs/memory/designer/design-templates-catalog-and-look.md, docs/memory/commerce/product-bundles.md
