---
name: product-attribute-several-goes-out
description: What leaves the shop of a product with several options of a marked attribute: API rows, Workspace changes, feeds, pack and pick sheets, assistant facts and screen fill, marketplace listings
module: product_several_options
---

## How does the API take and give them?
- `GET /products` gives a row for each option of a marked attribute; `POST /products` and `PATCH /products/{id}` take the rows back as they were read. `attributes` stays the whole list: one row sent leaves that one option.
- A second option of an attribute without the mark: 422 on `attributes`, as before. The same option of a marked one named twice counts once. At most 1,000 rows (`PG_PRODUCT_OPTIONS_MOST`; before it 20, and a part fits thirty machines).
- `pg_product_options_held()` is the rule, for the API and the Workspace alike. `pg_product_options_locked()` runs the write under `pg_product_attribute_several_lock()` with the marks read again: an attribute whose mark went meanwhile keeps its first option.
- `POST /product-groups/variant-sets` refuses a marked attribute; a variant gets its qualities afterwards with `PATCH /products/{id}`.

## And a product change in the Workspace?
- The field `options` (`product_reach.php`) takes the same list, or an object whose value is an option id or a list of them. Its limit of 20 counts attributes. The rule is asked when the card is proposed and when it is applied; the card shows "Fits: A, B, C".

## What do feeds and papers print?
- `pg_product_option_values()` (feeds: title => options in one value) and `pg_product_option_texts()` (pack screen, pick list, pack and pick API, the assistant's facts: "Fits: A, B, C" once), both over `pg_product_several_rows()` and `pg_product_several_fold_rows()`: plain attributes first, a marked one's options in the attribute's own order, "No Thanks" left out.
- The feed's titles lose their closing colon and stand once: of two attributes of one title the first, a choice before a quality, keeps it and the other goes by its name (else "Title 2"). Before #22560 a quality labelled "Color" took the place of the variant's own "Color: Red" in the OpenAI feed's `variant_dict`.
- A feed carries options only for a product of a variant set, as before; the Google feeds name what an option means for every product (`product-attribute-meaning-goes-out.md`).
- The assistant's facts take 20 attributes, no longer 20 options.

## What does a marketplace get?
- Nothing of a marked attribute (`mp_listing_attributes()`): a variant attribute has one value, and one of thirty models would list the part as made for that model alone. The value chosen for the article in the Listings view still goes.
- A product on its attribute's "No Thanks" option has no value of it: the value chosen for the article goes, else a category that needs one refuses the product by name. Before #22560 a category taking free text got "No Thanks" as the size or the color.
- `marketplace_category_attributes` does not hold which attributes of a marketplace take several values, so the options are sent nowhere else; that needs a column.

## How does an assistant fill the ticks on Create and Edit Product?
- The card of a marked attribute (`[data-pg-several]`) is one field of the type `multi`, key `several_options:<attribute id>`, with what is ticked told as `now` (`pg_assistant_fill.js`). Before, each check box was a field of its own, named by its option without the attribute. A value is the whole list; Undo puts the ticks back.

## Test?
- `tests/product_several_goes_out_test.php` (a small shop in SQLite: `tests/helpers/product_several_goes_out_run.php`).

Related: docs/memory/commerce/product-attribute-several.md, docs/memory/commerce/product-attribute-several-on-product.md, docs/memory/commerce/variant-set-member-api-hold.md, docs/memory/workspace/assistant-screen-fill-product.md
