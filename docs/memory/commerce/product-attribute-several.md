---
name: product-attribute-several
description: The attributes no shopper chooses by (qualities, views) and the mark "A product can have several of these": which readers ask which question, what is refused, the lock
module: product_attribute_several
---

## What is the mark for?
- A quality of the product (the models a part fits, what it is made of), never a shopper's choice (#19415, PR #19807). The switch is in the Name and label card of Create / Edit Product Attribute, for a quality; the API and the Workspace's change kind `product_attribute` have it as `several`.

## Who says which attributes are no shopper's choice?
- `pg_product_attribute_several_ids()` (`includes/fn/product_attribute_several.php`) alone: every attribute whose use is `quality` or `view`, marked or not; `true` reads again. Around it: `pg_product_attribute_without_several()` for a list keyed by attribute id, `pg_product_attribute_several_sql()` for a query. The settings behind it: `product-attribute-kinds-model.md`.
- The mark belongs to a quality. Without its column every attribute is a choice: no switch, the API answers `several: false` and refuses `true` with 503.

## Which places leave them out?
- The classic product page (`get_catalog_detail.php`, both branches), the designer's (`widgets_catalog.php`), the options an add to cart form posts (`classic_catalog.php`).
- Every variant set check of `variant_set_members.php`. Create Product's cards, marketplace listings, the barcode label.
- The attributes list of Edit Product Group; the copies of a product group.
- The catalogue's filter shows a quality on purpose and leaves out a view.

## Which places ask how many options a product may hold?
- `pg_product_attribute_hold_ids()` (the mark, and views): Edit Product's save and its cards (a quality of one option keeps its card there), a product's `attributes` in the API and the Workspace. `pg_product_attribute_marked_ids()`: the ticks, the form's switch.
- What a page or a feed prints ("Fits: A, B") asks for the qualities; a view is no property and is not printed.

## What is refused?
- The mark on an attribute that tells two members of a variant set apart (compared on everything else they have, one without the option counts as different): the sentence names the sets. API: 409 `attribute_in_use`.
- Taking it off while a product holds two options of it: names the products.
- A marked attribute in a new variant set, on every path through `pg_catalog_variant_set_check()` (Create Product, the API, a Workspace card, the import, supplier feeds), and in the list Edit Product Group posts.
- A category (Display Type browse) turned into a set, or a product put into a set, by any route, when only the mark's attribute sets it apart from another: the set check's own refusal.
- A browse category never refuses the mark: every link the software makes sends it to the catalogue page. Its product page opened by hand then lists the products by name and price.

## Why does the mark not ask product groups to let go of it?
- Edit Product Group writes every attribute of a group's products to `product_groups_attributes_xref`, a plain category's too, and has no button to take one off. Where the attribute tells nobody apart, giving the mark deletes those rows. Architect (2026-12-24): refused only where it tells a set's members apart. The form names, before the save, the sets that lose the selector.

## How do two people saving at once meet?
- `pg_product_attribute_settings_write()` checks again under `pg_product_attribute_several_lock()` (GET_LOCK); the writers of a variant set and of a group's attributes take the same lock. `pg_variant_whole_write()` holds it from before its transaction to after the commit, or the mark would not see the set. The mark waits 10 seconds, then says so.
- The form posts what it was drawn with (`kinds_shown`): left open, it puts back nothing another person changed.

## Test?
- `tests/product_attribute_several_test.php`.

Related: docs/memory/commerce/product-attribute-several-on-product.md, docs/memory/commerce/products-variant-model.md, docs/memory/commerce/variant-set-axis-change.md
