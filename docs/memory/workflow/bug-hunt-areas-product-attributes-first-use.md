---
name: bug-hunt-areas-product-attributes-first-use
description: The bug hunt of product attributes first use (after #12987, 2026-12-04): four faults fixed, what was read clean
---

## Which area was hunted?
- `[plan:product-attributes-first-use]` PA1 (#12987): an attribute's title from `pg_product_attribute_title()`, the attribute form's help lines. Every reader of `product_attributes.label`, a translated title, empty, spaces-only and HTML-bearing titles and options.
- Option removal and the stock counts were left out (read by `bug-hunt-areas-product-variants-stock.md`).

## What did the hunt's PR fix?
- Designer catalog detail widget: a product of a set without an option of an attribute could not be picked, and the 'No Thanks' option the form's help line promises was never offered (`product-attribute-no-thanks.md`).
- Workspace variant set change card and translation extraction chose the title by hand: a label of spaces only (the API stores it) gave a blank heading, and translation offered no text while the page printed the name. Both call the helper now.
- Product attributes list: a label of spaces only showed blank, not [No Label].

## What was read clean?
- Escaping of titles and options: classic page rows and pick lists, the widget's picker in all four styles, the attribute filters, Duplicate Products, the product group's sort screen, the attributes list, the packing and pick lists.
- Cart, order screen, order and invoice e-mails show the product row's own texts, no attribute title. No CSV export carries attributes.
- Marketplace listings match by the attribute's name on purpose (`marketplace-variant-attributes.md`); the API gives the stored label (`product-attribute-title.md`).
- Feeds cut the title's closing colon before using it as the variant key.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/product-attribute-title.md
