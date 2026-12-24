---
name: order-form-schedule-open
description: Order Form's recurring_schedule opened into elements: heading, labels, hint and the three controls named by the server per product; what it does with a control taken away
module: widgets_order_form
---

## What was opened?
- The Order Form widget's row section `recurring_schedule`, on the model of [[shipping-address-verified-open]]: "Convert to design elements" on the section's panel puts a `fieldset` in its place with its heading, Frequency, Number of Payments with its hint, and Start Date, each a box of a label and a control. Before, a designer could select or style none of them.
- A saved page keeps its section and the same output; nothing converts by itself. A newly placed Order Form widget has the schedule opened in its row.

## How does the server find the controls?
- By name, as a row's `product` and `donation`: the tree names them `recurring_payment_period`, `recurring_number_of_payments` and `recurring_start_date`; the site puts `_<product id>` behind the name and gives the control its id, value, options, length and the date box's calendar (`pg_of_schedule_open()`). A control can be moved and styled; its name is what makes it work.
- Section and elements are printed from the same values (`_pg_of_schedule_values()`), so the frequency words and the start date follow the site's language and date order, never the panel's.

## Which flags and tokens came with it?
- Row flags `schedule_payments_required` (the star of Number of Payments) and `schedule_start_shown` (ClearCommerce sets the start itself); row token `__schedule_payments_help` (the hint). The box and its `fieldset` show by `has_recurring_schedule`, so a product without a schedule prints nothing.

## What if a designer takes a control away?
- `order_form.php` refuses a schedule without its required fields, so a missing required control comes back beside the ones left, on the site only. A second copy of a control is not printed. With all three gone the schedule was taken off the row, as when the section is deleted.

Related: docs/memory/designer/order-form-widget.md, docs/memory/designer/canvas-closed-blocks-widgets.md, docs/memory/designer/widget-default-parts-cart-schedule.md
