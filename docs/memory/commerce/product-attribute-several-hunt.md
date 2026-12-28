---
name: product-attribute-several-hunt
description: A product with several options of one attribute, walked from the panel to the feeds, the marketplaces, the papers, the API and the assistant: what was mended, what read clean, what was left
module: product_several_options
---

## What was looked at?
- The mark "A product can have several of these", the ticks on Create and Edit Product, the copies, the import and export, the catalogue's filter, the product page, feeds, marketplaces, papers, the API and a change card in the Workspace.

## What was mended (#22560)?
- Product feeds: a quality whose title is also that of the attribute a set is chosen by ("Color") took the variant's choice out of `variant_dict`: `pg_product_option_values()`.
- Marketplace listings: a product on the "No Thanks" option was sent with "No Thanks" as its color or size, and past the value chosen for its article: `mp_listing_attributes()`.
- Workspace changes and the assistant's cards: a change of a quality alone was refused where two products of the variant set already had one choice: `ws_pr_check()`.
- Price and barcode labels: "No Thanks" was printed beside the product's name: `pg_product_label_data()`.

## What read clean?
- The mark given and taken off, the variant sets' hold, the ticks of Edit Product and their lock, the copies of a product, a group and a whole set, an attribute's options list, the feeds' colors and materials, the catalogue's filter, chips and search, the classic catalogue and product page, the designed variant picker, packing slips, pick lists, returns, the API's attributes and products, the option names' translations, the assistant's filling of the form.

## What was left?
- Undo of a card that took an option of a view attribute off a product gives the option back without its picture: a change compares and writes the ids alone (`docs/memory/workspace/workspace-product-reach-change.md`).
- No marketplace or feed reader was asked for real; a shop of 50,000 products was read in code, not measured.

Related: docs/memory/commerce/product-attribute-several.md, docs/memory/commerce/product-attribute-several-on-product.md, docs/memory/commerce/product-attribute-several-goes-out.md
