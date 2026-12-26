---
name: return-fit-for-sale-boxes
description: The "Fit for sale" boxes of a return and of a counter sale's return are read as typed: "1,5" is refused and its box marked, "1.250" is 1250 where the site groups that way
module: returns_stock, returns_stock_form
---

## How are the "Fit for sale" boxes read?
- By `pg_cart_posted_quantity()`, as the "To return" boxes are ([[return-record-quantity-boxes]]): digits, or a figure grouped by the site's thousands mark. They are text boxes with the digit keyboard, a set's parts (`part_<line>_<product>`) too.
- `pg_return_stock_figure()` is the one reader, for `pg_return_stock_posted()` (the return's screen, both forms) and `pg_return_stock_short()` (a counter sale's form): text of the digits, `''` for an empty box, `false` for anything else.
- `false`, not the typed text: `pg_stock_clean_quantity()` takes "1.000" as 1, which on an English site is no whole number a person typed there.
- Before, a number box handed "1,5" over as an empty box: a counter sale's form took that as all of them, and in some browsers it became 15.

## What does an empty box mean?
- On the return's screen: nothing is said of the line, no stock moves. On a counter sale's form: all of them are fit.

## How is a refusal shown?
- `pg_return_stock_check()` answers "Mug: the units fit for sale are a whole number from 0 to 3." at the top of the screen, and nothing of the return is written or moved.
- The box keeps what was typed. The form marks it itself, from the text it is given back (`pg_return_stock_box_html()`): no whole number, or more than the box takes.

## What does the form's script do?
- It counts the units not fit with the same reading: the server hands it the site's thousands mark. While a box cannot be read it shows no count and leaves the fields as they are.

## And the API?
- `fit_quantity` follows no site's separators: a whole JSON number, or text of digits alone. Text such as "1.000" or "1,5" is refused with 422, as the `quantity` of a new return is.

Tests: `tests/returns_stock_boxes_test.php`.

Related: docs/memory/commerce/order-returns-goods-into-stock.md, docs/memory/commerce/storefront-whole-number-boxes.md, docs/memory/api/api-returns-goods.md, docs/memory/ui/decimal-boxes-are-text.md
