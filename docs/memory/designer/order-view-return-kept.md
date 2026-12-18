---
name: order-view-return-kept
description: A refused return request on the order view (widget and classic) comes back with the quantities, reason and note the customer sent; how the values travel and where they are read (PR #16475)
module: returns
---

## What does the customer see after a refused return request?
- My Account > an order's view, "Request a return" (the order view widget and the classic view order page).
- When `order_return.php` refuses the request (no reason chosen, "Another reason" without a note, no item or quantity chosen, "Too many return requests in a short time"), the page shows the red answer ("Choose a reason for the return.", "Tell us why you are returning the goods.", "Choose at least one item to return.") and the form of that delivery keeps each row's quantity, the chosen reason and the note.
- Before #16475 the form came back empty and everything had to be filled again.
- A successful request keeps nothing: the form comes back empty. Other deliveries' forms stay empty.

## How do the values travel?
- `order_return.php`, on a refused `request` only (the hourly limit included), stores the posted `ship_to_id`, `qty`, `reason`, `note` and the order id in liveform `order_receipt`, field `return_request` (`assign_field_value()`).
- The order view widget reads it before its messages node renders (the node wipes the liveform after printing the answer, so a reload shows an empty form); the classic page (`get_view_order_screen_content.php`) reads it before `remove()` and hands it to `pg_return_classic_block()`.
- `pg_return_form_sent($stored, $order_id)` cleans it: another order's values are ignored, a quantity must be a whole number (else `0`), an unknown reason is dropped, the note is cut to `PG_RETURN_NOTE_MAX` whole characters.
- `pg_return_form_html()` takes it as `$form['sent']` (the classic page and the widget's old `__return_form` token).
- `pg_sw_list_order_return_form_rows($deliveries, $sent)` writes them into the rows: `__return_item_qty` (the quantity box's `value`, `0` by default), `__return_delivery_note` (the note box's text), and `selected` on the chosen `<option>` of `__return_reason_options_html`.

## How are the values escaped?
- `__return_item_qty` and `__return_delivery_note` are raw row values; the token pass escapes them once. The reason options are raw markup built with `h()`; only a code of `pg_return_reasons()` can be marked. `pg_return_form_html()` escapes the quantity and the note with `h()`.

Tests: `tests/order_view_return_kept_test.php`. Related: designer/order-view-forms-hunt.md, designer/widget-default-parts-order-forms.md
