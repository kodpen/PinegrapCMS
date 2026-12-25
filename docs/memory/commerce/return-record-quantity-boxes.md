---
name: return-record-quantity-boxes
description: Record a Return Request (add_return.php): the To return boxes are read as typed, "1,5" is refused with the product named, "1.250" is 1250 where the site groups that way
module: returns
---

## How are the "To return" boxes read?
- As the storefront's return form reads its own (#20182): by `pg_cart_posted_quantity()`, digits or a figure grouped by the site's thousands mark. They are text boxes with the digit keyboard: a number box dropped the comma of "1,5" and 15 was recorded.
- `pg_return_staff_quantities()` gives the numbers and leaves anything else as typed; `pg_return_staff_quantity_errors()` names each product whose box holds no whole number ("Mug: enter the number of items to return as a whole number."). Nothing is recorded then.

## How is a refusal shown?
- The box is marked and keeps what was typed; the sentence stands in the notice at the top alone (`_error_qty_<line>`): under a box this narrow it ran to ten lines on a phone.
- More than is left is still refused by `pg_return_check_lines()`.

## Tests?
- `test_returns_staff_request_quantities_as_typed` in `tests/returns_staff_request_test.php`.
