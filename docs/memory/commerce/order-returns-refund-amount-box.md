---
name: order-returns-refund-amount-box
description: View Return's "Amount to refund" box is a text box (5,00 was sent as 500) and what the server makes of 5,00, 5.00, 1.234,56 and 1.500
module: returns
---

## Why is the box a text box?
- `view_return.php` draws it with `inputmode="decimal"` and fills it with `pg_format_input_amount()`. As a number box it dropped the comma in an English browser: `5,00` was sent as 500, and 500.00 was refunded instead of 5.00 (#18514).

## What does the server read?
- `pg_return_amount_cents()`: `5,00` and `5.00` are both 500 minor units.
- A grouped or doubtful figure (`1.234,56`, `1,234.56`, `1.500`) is refused beside the box and stays in it, never guessed: it is money going out.
- A figure above what is left on the order is refused by `pg_return_refund()`.

## Tests?
- `tests/return_refund_amount_box_test.php`; the reader itself in `tests/returns_test.php`.
