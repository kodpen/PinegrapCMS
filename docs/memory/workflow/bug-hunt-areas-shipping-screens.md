---
name: bug-hunt-areas-shipping-screens
description: Bug hunt of the Shipping Methods and Zones screens after SM1 and SZ1 (2026-12-02): No zone and No country marks, fee help, lists, quick edit, delete confirmations
---

## Which area was hunted?
- The panel's shipping method and shipping zone screens after plan shop-desk-first-use's SM1 and SZ1: `includes/forms/shipping_method_form.php`, `includes/forms/zone_form.php`, `add_`/`edit_shipping_method.php`, `add_`/`edit_zone.php`, `view_shipping_methods.php`, `view_zones.php`, `includes/fn/shipping_method_list_edit.php`, `includes/fn/zone_list_edit.php`, the two weight points help lines of `product_builder.php`.
- The help lines were read against `update_shipping_cost_for_ship_to()` in `shipping.php` and the marks against `get_valid_zones_for_destination()` (`includes/fn/ecommerce.php`).

## What did the hunt's PR (#12937) fix?
- A zone with states but no country showed no warning, notice or `No country` badge, though checkout matches states only inside a zone's countries: now counted by countries (`ui/zone-no-country-and-fee-help.md`).
- The Edit Country delete confirmation missed zones left with states but no country (`ui/commerce-delete-confirm.md`).
- The "Skip the first item" help said "the first item in the cart"; it is the first line without free shipping, for each delivery address.
- Edit Shipping Method's Delete was held back by an emptied, required Display Name: now `formnovalidate`.
- A form opened before a zone was deleted linked the dead zone; the list counted it as a zone, so no `No zone` badge. Now only existing zones are linked, the list joins `zones`, and the notice reads the stored links.
- At 390 px the methods list's Message ran past the card and was cut (a fixed `min-width`).

## What was read clean?
- Every fee help line against `update_shipping_cost_for_ship_to()`; the Protected help against `get_protected_shipping_method_filter()`; the product's weight points help.
- The No zone warning, notice and badge; a quick edit that empties Allowed Zones (the answer redraws the name cell with the badge); the zones quick edit; escaping of an HTML-looking name in lists, forms, notices and confirmations; twin country labels in the pickers; the shipping method and zone delete confirmations.
- On the sandbox: both lists, Create and Edit of both, at 1440 and 390 px, light and dark; no PHP notice or console error.

## What was seen and left?
- A zone with a country that has states in the database matches only the states it lists (`get_valid_zones_for_destination()`): a zone with a country and none of its states matches almost nothing, and the forms do not say so. A product rule, not marked.
- A method whose zones all match no address shows no `No zone` badge; the plan marks only a method with no zone.
- Two zones of one name read alike in Allowed Zones and the list's Zones column.
- Tax zones match a state by its code across countries: issue #12948.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/shipping-method-no-zone-and-fee-help.md, docs/memory/ui/zone-no-country-and-fee-help.md
