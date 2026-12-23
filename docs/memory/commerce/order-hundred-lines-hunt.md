---
name: order-hundred-lines-hunt
description: Bug hunt (2026-12-23, PR #18421): an order of 100 lines with long names and SKUs, from the cart to prints, PDFs, return and API; PHP max_input_vars
module: post_vars
---

## What was the area?
- One order of 100 different products on a sandbox: Turkish letters, words of 60 letters, SKUs of 70 without a space, eight recipients, attributes, a product form of four fields. Placed by the real cart and checkout.

## What happens when a form has more fields than `max_input_vars`?
- PHP drops the last fields without a word (default 1,000). In the cart the CSRF token went with them, so every update and the checkout answered "session expired" and the order could not be placed.
- `pg_post_vars_restore()` (`includes/fn/post_vars.php`, called in `init.php` before the firewall's second pass) reads an urlencoded body again from `php://input`, up to `PG_POST_VARS_MAX` (10,000) fields, only when the body carries the session's token.
- A multipart body cannot be read again: `pg_post_vars_refuse_lost()` stops the request, says nothing was saved and names `max_input_vars`. It goes by PHP's own warning, read at the top of `init.php` (later code clears it), so a form whose token came before the lost fields is stopped too.

## What else was fixed?
- Printed order, packing slip, picking list: a long SKU pushed quantity and amounts off the sheet. The cells break (`overflow-wrap: anywhere`; `break-word` does not narrow a column), figures do not; long tables repeat their head.
- Purchase order PDF: the same with the totals. Line number 100 broke into "10" and "0" in the invoice, delivery note and purchase order PDFs: the number cell is `td.no`, which never wraps.
- Create return and the return's own screen: a long SKU pushed the quantity box out of the card. The product cell is `text-break` with a minimum of 6.5rem, which still fits at 390 px.
- Pack: a long code ran over the units.
- Pinned by `tests/post_vars_test.php`, `print_long_order_test.php`, `erp_document_long_lines_test.php`, `return_long_names_test.php`.

## What went to issues?
- #18424 the cart takes over five seconds a request; #18425 View Order on a phone; #18426 receipt page and My Account order; #18427 receipt e-mail; #18428 express order's script without a card method.

## What read clean?
- Totals: the order, its ERP invoice, the invoice PDF (15 sheets), the plain-text receipt and `orders.get` of the Site API agree to the cent; the API gives all 100 lines and eight shipments.
- Order export, reorder (100 lines, 303 units back), saving View Order, the wave screen.

## What was not tried?
- Carrier labels (no carrier account on the sandbox), a real printer, a real mail program.
