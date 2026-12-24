---
name: design-template-sample-product-note
description: No public text of a design template's sample product speaks to the owner: the Details lines are for the visitor, sites already installed keep their old line
---

## Who does a sample product's text speak to?
- To the visitor only: the `'details'` lines of a template's `'catalog'` are printed on the Details tab of every product `_pg_tpl_catalog()` makes and stored in `products.details`, so they say what a buyer needs (delivery, returns, collection).
- "Change its name and price in the catalog, or remove it" is an owner's sentence and never stands there, nor in a product's title, description, keywords or gift card e-mail (`tests/design_template_sample_product_note_test.php`). Before, 35 shop templates ended the Details tab with it and a site opened to visitors showed it on every product; the Store and the Boutique still do (bug #19456).

## Do sites already installed change?
- No: the line is stored with each product and an update rewrites no owner's product text. The owner deletes the line in the product's Details.

Related: docs/memory/designer/design-templates-catalog-and-look.md, docs/memory/designer/design-template-sample-figures-words.md
