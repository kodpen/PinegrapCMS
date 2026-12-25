---
name: product-attribute-several
description: The mark "A product can have several of these" on a product attribute (product_attributes.several): what it is for, which selectors leave a marked attribute out, what is refused, the lock
module: product_attribute_several
---

## What is the mark for?
- A quality of the product (the models a part fits, what it is made of), never a shopper's choice (#19415, PR #19807). The switch is in the Name and label card of Create / Edit Product Attribute; the API and the Workspace's change kind `product_attribute` have it as `several`.

## Who says which attributes are marked?
- `pg_product_attribute_several_ids()` (`includes/fn/product_attribute_several.php`) alone, read once a request; `true` reads again. Around it: `pg_product_attribute_without_several()` for a list keyed by attribute id, `pg_product_attribute_several_sql()` for a query. No reader names the column.
- Without the column (`pg_product_attribute_several_ready()`) no attribute is marked, the form draws no switch, the API answers `several: false` and refuses `true` with 503.

## Which places leave a marked attribute out?
- The classic product page (`get_catalog_detail.php`, both branches), the designer's product page (`widgets_catalog.php`), the options an add to cart form posts (`classic_catalog.php`): a page drawn before the mark may still post it.
- Every variant set check of `variant_set_members.php`: two members apart only by it clash, a product with nothing else has no combination.
- The attributes list of Edit Product Group; the copies of a product group.
- Not the catalogue's attribute filter: it shows them on purpose.

## What is refused?
- The mark on an attribute that tells two members of a variant set apart (compared on everything else they have, one without the option counts as different): the sentence names the sets. API: 409 `attribute_in_use`.
- Taking it off while a product holds two options of it: names the products.
- A marked attribute in a new variant set, on every path through `pg_catalog_variant_set_check()` (Create Product, the API, a Workspace card, the import, supplier feeds), and in the list Edit Product Group posts.
- A category (Display Type browse) turned into a set, or a product put into a set, by any route, when only the mark's attribute sets it apart from another: the set check's own refusal. A set whose products have no options at all takes such a product as one more without options, listed by name.
- A browse category never refuses the mark: every link the software makes sends it to the catalogue page. Its product page opened by hand then lists the products by name and price.

## Why does the mark not ask product groups to let go of it?
- Edit Product Group writes every attribute of a group's products to `product_groups_attributes_xref`, a plain category's too, and has no button to take one off. Where the attribute tells nobody apart, giving the mark deletes those rows. Architect (2026-12-24): refused only where it tells a set's members apart. The form names, before the save, the sets that lose the selector.

## How do two people saving at once meet?
- `pg_product_attribute_several_save()` checks again under `pg_product_attribute_several_lock()` (GET_LOCK); the writers of a variant set and of a group's attributes take the same lock. `pg_variant_whole_write()` holds it from before its transaction to after the commit, or the mark would not see the set. The mark waits 10 seconds, then says so.
- The form posts what its switch stood at (`several_shown`): a form left open does not put back a mark another person changed.

## Test?
- `tests/product_attribute_several_test.php`.

Related: docs/memory/commerce/product-attribute-several-on-product.md, docs/memory/commerce/products-variant-model.md, docs/memory/commerce/variant-set-axis-change.md
