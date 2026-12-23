---
name: product-screen-typed-figures
description: What the Tax Rate, variant Unit Price and bundle discount boxes of Create / Edit Product read and refuse, and which quick edits of the Products list queue the marketplaces
module: ecommerce, bundles
---

## What do Tax Rate, a variant's Unit Price and the bundle discount read?
- All three are text boxes with a decimal keypad, comma or point (`ui/decimal-boxes-are-text.md`). The first two were number boxes: in an English browser `7,5` became 75 and `12,50` became 1250 (#18515).
- They show a stored figure with the panel's decimal mark: `pg_number_separators()` in PHP, `typedPrice()` in `assets/js/product_builder.js` for the rows of the variant table.

## What does the save refuse, and is the typing kept?
- Tax Rate: not a number, or outside 0 to 100. The save stored an unreadable rate as empty (the zone's rate) and 150 as 100.
- A variant's Unit Price: a minus sign, no digit, a letter between digits (`1e5`), or more than the column holds; the sentence starts with the row's code. The number box held the sign, `pg_pb_price_to_cents()` drops it.
- Discount on the Sum (%): not a number, or outside 0 to 100, only while the bundle is on and priced as the sum: the box is hidden otherwise and must not block a save. It was saved as 0 without a word, so the bundle sold at the full sum.
- The page stops the save itself and says why under the box, so nothing typed is lost: the tax box by its pattern, the other two in the form's submit (`rowPriceProblem()`, `discountReadable()` in `product_builder.js`, twins of the server's rules; a test holds them together).
- The server asks again before anything is written (`pg_pb_validate_product_post()`) and answers with the sentence and "Go back". That alone does not keep everything: the page is loaded again, and the rows of the variant table and every box with `autocomplete="off"` come back empty. A new check on this screen needs its half in the page.
- `pg_bundle_discount_bp_from_input()` still answers 0 for what it cannot read; a caller that takes typed text asks `pg_pb_bundle_discount_problem()` first.

## Which quick edits of the Products list reach the marketplaces?
- Enabled, Unit Price, Inventory Quantity, Product ID / SKU, Weight and Taxable (`pg_pb_quick_update()`): the row's columns that `mp_product_row()` or a listing sends. Taxable was missing, so the listing kept the old VAT rate until another save (#18557).
- The other fields of the list are not sent by any connector: sizes, shipping flags, form, quantities, recurring payment, membership, BCC addresses.
