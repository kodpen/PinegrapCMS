---
name: product-screen-help-lines
description: Create and Edit Product, one help sentence a setting: where the sentences stand, which rows have none on purpose, and how the panel's assistant reads them
module: assistant_panel
---

## Which rows of the product screen say what they are for?
- Every setting of `product_builder.php` whose title does not say what it changes for the shop or the buyer. Both screens draw them with `pg_pb_render_product_screen()`, so a sentence is written once.

Related: docs/memory/ui/product-ease-round.md, docs/memory/ui/field-help-describedby.md, docs/memory/workspace/assistant-screen-view.md
