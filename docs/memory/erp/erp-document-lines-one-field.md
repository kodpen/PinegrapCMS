---
name: erp-document-lines-one-field
description: The ERP editor sends its lines as one JSON field (lines_packed) with a lines_end mark, so max_input_vars never cuts them; Minimum stock posts its ticked ids and offers the next order past 200
---

## Why does the invoice editor send its lines in one field?
- A line has some thirteen fields. Past PHP's `max_input_vars` (1,000 by default) PHP dropped the rest: an order of 200 lines was saved with 77, and nothing said so (#18522, fixed in #18549). Invoices, quotes and purchase orders share the editor.
- `erp_invoice_editor.js` listens to the form's `formdata` event, takes `lines[n][field]` out of what is sent and puts them in `lines_packed` as JSON. The boxes stay as they were in the page, so Back still shows them.
- `erp_invoice_form_read()` and `erp_invoice_form_lines()` put the packed lines back as `lines` in the session form (`erp_invoice_form_take_packed()`); a screen reads nothing new.
- Never read `$_POST['lines']` on these screens: it is not there.

## What if the script does not run?
- The fields are sent as they are. The hidden `lines_end` stands behind the lines; a post with `lines` and without it was cut (`erp_invoice_form_cut()`), and the screen ends with an error page and a Go back link. Nothing is saved, and the cut lines are not kept in the session.

## How do Minimum stock's ticked products reach the order?
- "Purchase order for the selected" posts `products_fill=1` and one field `products` with the ids and commas (`erp_purchase_order_product_ids()`). As an address, 453 products passed the 8 KB a server takes. `?products[]=` still works.
- The post fills the form, replaces one left in the session and saves nothing, as Stock Planning's does (`erp-stock-plan-screen.md`).
- An order holds 200 lines (`ERP_MANUAL_MAX_LINES`). The products past that are counted above the form with "Open another order for them", which posts them to a new window, order after order. They ride in `products_rest`, so a refused save keeps the offer.

## Why does the delivery note editor not have the field?
- It loses no line. `pg_post_vars_restore()` (`includes/fn/post_vars.php`, run by `init.php`) completes any form that is not multipart and carries the session's token, up to 10,000 fields. Tried with 200 lines (1,021 fields) at `max_input_vars` 300: all saved (`tests/erp_long_documents_test.php`).

## What about the quantities after a refund?
- View Return keeps them in the session (`erp-return-refund-hand-off.md`). View Order still carries a quantity per line in the address (#18544).

Tests: `tests/erp_purchase_order_many_products_test.php`.
