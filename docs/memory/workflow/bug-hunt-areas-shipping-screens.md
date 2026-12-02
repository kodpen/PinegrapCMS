---
name: bug-hunt-areas-shipping-screens
description: Bug hunt of the Shipping Methods and Zones screens after SM1 and SZ1 (2026-12-02): No zone and No country marks, fee help, lists, quick edit, delete confirmations
---

## Which area was hunted?
- The panel's shipping method and shipping zone screens after plan shop-desk-first-use's SM1 and SZ1: `includes/forms/shipping_method_form.php`, `includes/forms/zone_form.php`, `add_`/`edit_shipping_method.php`, `add_`/`edit_zone.php`, `view_shipping_methods.php`, `view_zones.php`, `includes/fn/shipping_method_list_edit.php`, `includes/fn/zone_list_edit.php`, the two weight points help lines of `product_builder.php`.
- The help lines were read against `update_shipping_cost_for_ship_to()` in `shipping.php` and the marks against `get_valid_zones_for_destination()` (`includes/fn/ecommerce.php`).

## What did the hunt find?
- In progress.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/shipping-method-no-zone-and-fee-help.md, docs/memory/ui/zone-no-country-and-fee-help.md
