---
name: order-form-schedule-open
description: Order Form's recurring_schedule opened into elements: heading, labels, hint and the three controls named by the server per product; what it does with a control taken away
module: widgets_order_form
---

## What was opened?
- The Order Form widget's row section `recurring_schedule` (#20158), on the model of [[shipping-address-verified-open]]: "Convert to design elements" on the section's panel puts a `fieldset` in its place with its heading, Frequency, Number of Payments with its hint, and Start Date (`pg_of_part()`, twin `_sdOrderFormPart()`). Before, a designer could select or style none of them.
- A saved page keeps its section and the same output; nothing converts by itself. A newly placed Order Form widget has the elements in its row.

## How does the server find the controls?
- By name, as a row's `product` and `donation`: `recurring_payment_period` (a `select`), `recurring_number_of_payments`, `recurring_start_date` (an `input`). `pg_of_schedule_open()` puts `_<product id>` behind the name and gives the control its value, options, length and the date box's `data-pg-date`; an id of the designer stays. A control can be moved and styled; its name is what makes it work.
- The start date's box is always `type="text"`: the visitor types it in the site's order, which `validate_date()` reads.
- Section and elements print the same values (`_pg_of_schedule_values()`), so the frequency words and the date follow the site, never the panel. `count_refused` marks the number of payments (`is-invalid`) when the form came back because of it.

## Which flags and tokens came with it?
- Row flags `schedule_payments_required` (the star of Number of Payments, an element in the label's sentence) and `schedule_start_shown` (off for ClearCommerce, which starts the schedule itself), from `_pg_of_schedule_rules()`; row token `__schedule_payments_help` (the hint).
- The `fieldset` shows by `has_recurring_schedule`. The section took its box away from a product without a schedule, so the converted box gets the same condition unless it has one of its own.

## What if a designer takes a control away, or copies one?
- `order_form.php` refuses the product without its required fields, so a missing required one comes back after the fields left, on the site only (`_pg_of_schedule_restore()`). With all three gone nothing comes back, as when the section is deleted.
- A copy is not printed, nor a section beside the elements. A product without a schedule keeps no control even where the conditions were removed; the label, hint and `fieldset` go with it.

Related: docs/memory/designer/order-form-widget.md, docs/memory/designer/canvas-closed-blocks-widgets.md, docs/memory/designer/widget-default-parts-cart-schedule.md
