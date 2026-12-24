---
name: variant-set-whole
description: A variant set made whole in one request or card: axes, options and the category by name, made when missing and never twice; shared fields; each variant's barcode, pictures and price
module: variant_set_whole
---

## Where does it live?
- `includes/fn/variant_set_whole.php`, for `POST /product-groups/variant-sets` and the Workspace's `variant_set` card alike: `pg_variant_whole_plan()` reads only and says what is new, `pg_variant_whole_make()` makes the attributes, options and category, `pg_variant_whole_write()` does it all. A field given to one is given to the other: `tests/api_variant_set_rows_test.php` compares the two lists.

## How is an axis named?
- By its ids, or by its words: a variant's `attributes` pair is {attribute_id, option_id} or {attribute, option}; `price_rules` take the words too. `axes` ({name, options}) says the order of the attributes and of the options, and holds the rows to it.
- An attribute or an option the shop has is found by its words, an attribute by its name or by the label customers see: spaces, capital letters, the Turkish I and the German ß do not make another one ("Beden", "beden ", "BEDEN"; "Größe", "GRÖSSE"). One it has not is made with the set.
- The category by `parent_name`, in the same way; a new one goes under the top group and is on sale as the set is.

## What if one variant cannot be written?
- The whole set is refused with a sentence that names the variant (a SKU in use, another product's barcode, a picture the library has not, an attribute left out). The plan is read again under a lock at the write, and all of it is one transaction: no attribute, option or category is left behind.

## What is a variant called when none is given?
- As the product screen names a row nobody typed in: the set's name and the options, "Oxford Shirt Navy / S" (`pg_variant_whole_titles()`).

## Prices and measures?
- Minor units without tax; a compare-at price of the variant's own goes before the set's. The route takes weight in pounds and sizes in inches, whatever the site's Units; a card takes the unit beside the figure, "300 g" (`workspace/workspace-change-measures.md`).
- The card prints money as the panel does (`ws_money_out()`), so a yen shop reads "¥12,800.00" there as on every screen.

## What did a sandbox show?
- A US shop (4 colours, 5 sizes, dollars), a yen shop and a euro shop with 19% tax. Edit Product and Edit Product Group opened and saved such a set: names, options, prices, pictures, barcodes and members the same.

Related: docs/memory/commerce/catalog-variant-set-writer.md, docs/memory/workspace/workspace-variant-set-change.md

## Why does the route say so little of its fields?

- `product_groups_variant_sets_create` is within a few bytes of the 4,096 an MCP tool may take (`tests/mcp_tool_budget_test.php`): limits, defaults and the axes' rules are in the route's `details`. A new parameter there needs another text cut first.
