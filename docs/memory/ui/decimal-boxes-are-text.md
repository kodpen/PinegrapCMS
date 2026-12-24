---
name: decimal-boxes-are-text
description: A box for a price, rate, size or hours is type=text with inputmode=decimal, never type=number, which loses a typed comma; which boxes changed and which reader each uses
module: ecommerce
---

## Why not `type="number"`?
- A number box reads what is typed in the browser's language, not the page's. In an English Chromium `12,5` becomes `125`, `50,00` becomes `5000` and `1.234,56` becomes `1.23456`, each valid, so nothing warns and the server never sees the comma. Seen in Chromium with `step="any"`.
- A whole-number box has the same fault: `2,5` becomes 25, and `1.500` is 1.5.

## What does the box look like?
- `type="text" inputmode="decimal" autocomplete="off"` (`numeric` for a count). The server refuses what cannot be read and holds the bounds; `min`/`max` do nothing on a text box.
- A 0..100 percentage takes `pg_tax_rate_box_attributes()`: the same box with a pattern and a message.
- A stored figure is shown with the panel's decimal mark (`pg_number_separators()`), so a second save stores the same number.

## Which reader does a box use?
- PHP: `pg_parse_amount()` for money, `pg_whole_number_in_range()` for a count, `parse_tax_rate()` with `pg_tax_rate_problem()` for a rate, `pg_container_number_check()` for a container's size.
- Panel script: `pgTypedAmount()` (`assets/js/pg_typed_amount.js`), the twin of `pg_parse_amount()`, null when it cannot be read. Workspace: `typedNumber(text, kind)` in `workspace.js`.
- The panel's language decides an ambiguous `1.500` for money and counts; a rate, a size and hours always read it as 1.5.

## Which boxes were changed?
- Donation amounts on the cart, order form and express order; Total spent of a contact group; the counts of an offer (`1.500` pieces was 1, a fraction is refused).
- The classic sample site's own layouts of these pages (`data/backups/english_default/layouts/`) were changed too. A custom layout a running site already has keeps its number box until someone edits it.
- Tax rate of a tax zone, of the product list's Modify dialog and of the Paraşüt export; a zone's rate over 100 is refused, no longer saved as 100.
- Tax Rate and a variant's Unit Price on Create / Edit Product (`commerce/product-screen-typed-figures.md`).
- Cost, sizes and weight of a container; Quantity of Create Key Code (`2,5` made 25 codes, a Turkish `1.500` was refused).
- "Quantity for the next product" of Create Order (`0,385` added 385 pieces, #19486); the page steps it with the arrow keys, which a text box does not do itself.
- Quantity of a designed cart's row (`numeric`, #19487), with its steppers and arrow keys: `commerce/cart-refused-quantity-designed.md`. The quantity boxes of the classic cart, Express Order, order form and product page are still number boxes.
- Refund Amount of View Order (`5,00` gave 500 back); an unreadable amount is refused before the payment service is asked.
- The tax rate of a task time invoice was a text box already, but letters in it made a draft at 0%: refused now.

`tests/typed_number_boxes_test.php` pins them.
