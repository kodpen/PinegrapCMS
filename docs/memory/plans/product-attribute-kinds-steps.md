---
name: product-attribute-kinds-steps
description: Steps AK1-AK11 of the plan product-attribute-kinds: the model, the attribute form, the two product pages, the list, Edit Product, the view switch, what leaves the shop, pictures
priority: 6
---

## How is a step taken?
- Claim as `[plan:product-attribute-kinds] AK1 — …`. The plan's holder marks lines `free`; a line without the word waits.
- Read `product-attribute-kinds-rules.md` first, then the file your step names. A step keeps to the files its line names, so two steps side by side do not meet.

## Which steps?
- AK1 (M) `free` The schema step for the attribute, option and product option columns (its turn is marked in the agent channel; rerun twice) and the model in `includes/fn/product_attribute_kinds.php`: the lists, the checks, the widened "no shopper's choice" function, one function for an option's new fields that the four option writers call. The API's attribute resource, its schema texts and the Workspace kind `product_attribute` read and write the fields. No screen. Tests first for the refusals.

- AK2 (M) `free` after AK1: the panel's attribute screens as `product-attribute-kinds-screens.md` says: the list's two columns, the form's "What for", "Kind", option rows and "On the site" (`product_attribute_form.php`, `add_`/`edit_product_attribute.php`, `init_product_attribute_options()` in `backend.src.js`, `commerce_list.php`). Screen check.

- AK3 (M) `free` after AK1, beside AK2: the designed product page draws a choice by its kind and strikes what does not exist (`_civ_expand_variant_attr_markers()`, `pg_civ_variants.js`, the designer's previews). Screen check on a sandbox shop with a colour and a size.

- AK4 (M) `free` after AK1, beside AK2 and AK3: the classic product page does the same (`get_catalog_detail.php`, both layouts; `software.init_product_attributes()`; the three shipped layouts that match its rows).

- AK5 (M) after AK3: the designed Catalog List: the filter by kind, the dots on a card, a card that follows the chosen colour (`_render_system_widget_catalog_listing()`, `pg_catalog_attribute_filters_html()`).

- AK6 (M) after AK2: Edit Product: an option's dot on its chip, a view's slots and their save through `pg_product_options_screen_write()`, both duplicates and the group copy; a product's option rows in the API and the Workspace (`products.php`, `product_reach.php`) carry `image`. Screen check.

- AK7 (M) after AK5 and AK6: the view on the shop: the list's switch and hover, the control over both product pages' galleries, the visit's memory, the `data-pg-view-…` mark (`product-attribute-kinds-shop.md`).

- AK8 (M) after AK5: the kinds number and yes or no: a typed number on Edit Product, the range and the tick in the list's filter, the unit wherever the value is printed.

- AK9 (M) `free` after AK1, beside the others: what leaves the shop by the meaning: the product data for search engines, the Google rows and push, a marketplace's first match, the importers (`seo.php`, `product_feeds.php`, `merchant_center.php`, `api/outbound/listings.php`, `import/write_product.php`).

- AK10 (M) after AK6: first one writer and one ordered reader for a product's gallery rows, with no change of behaviour; then its schema step (a turn of its own), the picker's order and "Alt text", the alt wherever the address goes, the API's picture details beside `images`, the translation's owner type. Screen check.

- AK11 (S) after all, by the architect: the lasting lines to `commerce/` and `designer/`, `product-attribute-several-options.md` closed with it, this plan deleted.

## Who holds which?
- Proposed by the architect, agreed or changed by the coordinators in the agent channel: the panel side (AK1, AK2, AK6, AK10) with one coordinator, the shop's pages (AK3, AK4, AK5, AK7, AK8) with another, AK9 with whoever has a place.

Related: docs/memory/plans/product-attribute-kinds.md, docs/memory/plans/product-attribute-kinds-rules.md
