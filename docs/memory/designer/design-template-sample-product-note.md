---
name: design-template-sample-product-note
description: The text of a design template's sample product speaks to the visitor only; the go-live check tells the owner; which product counts as a sample; installed sites keep the old line
---

## Who does a sample product's text speak to?
- To the visitor only: the `'details'` lines of a template's `'catalog'` are printed on the Details tab of every product `_pg_tpl_catalog()` makes and stored in `products.details`, so they say what a buyer needs (delivery, returns, collection).
- "Change its name and price in the catalog, or remove it" is an owner's sentence and never stands there, nor in a product's title, description, keywords or gift card e-mail (`tests/design_template_sample_product_note_test.php`). Before, 35 shop templates ended the Details tab with it and a site opened to visitors showed it on every product; the Store and the Boutique still do (bug #19456).

## Do sites already installed change?
- No: the line is stored with each product and an update rewrites no owner's product text. The owner deletes the line in the product's Details.

## Who tells the owner, then?
- The go-live check, one line under "Worth a look" (`ui/launch-journey-go-live.md`), never a blocker.

## Which product counts as a sample?
- Architect (2026-12-24): one on sale while all three hold: a SKU of an opened template, that template's price for the base currency, and no picture or still the template's own. Another price, SKU or picture, disabling or deleting it clears it. No column and no setting keeps it.
- A template was opened when its catalog folder `pinegrap_<name>_catalog` exists; its own picture is a file in that folder. The picture alone was not enough: 30 of the 35 templates with a catalog give their products none.
- `pg_launch_journey_sample_fact()` (`fn/launch_journey_site.php`) reads the opened template's file only while the shop is on and only for the launch journey's facts, never on a public page; a file that cannot be read gives no line and no error. The hidden products of `'fees'` are not counted.
- Weak spot, accepted: an owner who keeps the sample price and adds no picture goes on seeing the line; it blocks nothing.

Related: docs/memory/designer/design-templates-catalog-and-look.md, docs/memory/designer/design-template-sample-figures-words.md
