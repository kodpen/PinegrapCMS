---
name: bug-hunt-areas-shipping-zones-add
description: Bug hunt of the create screens of shipping zones, tax zones, shipping methods and ship date adjustments against their edit twins (2026-12-10): two shipping method amount faults fixed
---

## Which area was hunted?
- `add_zone.php`, `add_tax_zone.php`, `add_shipping_method.php`, `add_ship_date_adjustment.php` against `edit_zone.php`, `edit_tax_zone.php`, `edit_shipping_method.php`, `edit_ship_date_adjustment.php`, and what both save.
- Read: `includes/forms/zone_form.php`, `tax_zone_form.php`, `shipping_method_form.php`, `ship_date_adjustment_form.php`, `includes/fn/store_zones.php`, `pg_shipping_method_save()` (`includes/fn/shipping_methods.php`), `pg_stock_pickup_columns()`, `pg_store_ship_date_adjustment_save()`, the list quick edit's amount rule (`shipping_method_list_edit.php`), `get_shipping_method_base_rate()` (`shipping.php`).

## What did the hunt's PR fix?
- A variable base rate band with a subtotal and an empty rate box ("free over 500") was dropped as no band, and with no other band the switch was saved off: the buyer paid the full base rate. An empty rate box is now 0, as the Base Rate box is (`pg_shipping_method_variable_base_rates()`).
- The shipping method form took any amount: one above the INT UNSIGNED column (42,949,672.95) was clamped by MySQL without a word, and an unreadable band amount was dropped. `pg_shipping_method_form_errors()` now refuses them through `pg_shipping_method_form_amount_error()` ("{var:1} is too large.", the quick edit's rule), the bands only while the switch is on; every amount box carries `data-inputmask-max`. Both screens share the form, so Create and Edit are fixed together.

## What was read clean?
- Each create screen runs the same checks, defaults and save as its edit twin: the name and rate checks of both zone forms (inline redraw), the tax rate through `parse_tax_rate()`, the No country and overlap warnings after a tax zone save, the No zone notice after a method save, the ship date adjustment checks (three-character prefix, existing method, one adjustment per prefix and method, 1-999 days, earlier or later) and its insert's columns.
- A pickup method's forced columns, the label link's carrier on a new method (no stored row), the create defaults of a new method against the edit screen's read-back.

## What was seen and left?
- Create Tax Zone redraws a blank name inline but ends a missing tax rate on the error screen, as Edit does; the box is `required` with `min`/`max`, so only a hand-made post meets it.
- Create Tax Zone shows no overlap box on a refused post (Edit does); the overlap is told on All Tax Zones after the save.
- A shipping method whose end time is before its start time is saved and never offered; Edit takes it too.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/shipping-method-shared-form.md, docs/memory/workflow/bug-hunt-areas-shipping-screens.md
