---
name: shop-desk-first-use-steps-2
description: Steps SM1, SZ1 and CS1 of shop-desk-first-use: the shipping method with no zone, help for the fee fields, the zone form, the product's weight points, the counter's product box
---

## SM1: how is a method with no zone shown?
- `includes/forms/shipping_method_form.php`, `view_shipping_methods.php`, `includes/fn/shipping_method_list_edit.php`.
- Form: while Allowed Zones is empty a warning line stands under the picker: "No zone is chosen: this method is offered to no address." The notice after a save with no zone repeats it. On a site with no zone at all the line offers "Create a zone".
- List: a "No zone" badge beside the name of such a method, in the look's warning colour.
- It warns and never refuses: a method being prepared is saved as today.

## SM1: how are the fee fields explained?
- One help line under each fee field, written from what `shipping.php` adds up (the worker reads its sum, about lines 130 to 230, and writes what it does): the base rate; a weight rate times the product's weight points times the quantity, primary and secondary; the item rate times the quantity; the zone's own rates on top.
- Under the card one line gives the whole sum in words, so a first method can be priced without trying an order.
- The three "Don't apply to first item" switches read "Skip the first item" (the Turkish through `php tools/tr_add.php`: "İlk ürünü sayma"), with a help line: one unit of the first line is left out of that rate.
- "Protected" gets a help line saying who is offered a protected method (`get_protected_shipping_method_filter()`).
- The list's headings are whole ("Primary weight rate"); a narrow column wraps, it is not cut.

## SZ1: what does the zone form say?
- `includes/forms/zone_form.php` and the zones list; `product_builder.php` for two help lines only.
- The zone's four fee fields get the help of SM1's wording: added to the method's own rate of the same name.
- A zone saved with no country and no state serves no address: the same warning on the form, a "No country" badge on the zones list.
- The country and state pickers add the code to a label two rows share (`pg_geo_label_disambiguate()`), as the countries list does: "Vatikan (VA)".
- Product screen: "Primary Weight Points" and "Secondary Weight Points" get one help line each: what a point is multiplied by and where the rate is set (Shipping Methods, Zones).
- If SM1 has not landed, SZ1 writes its help lines itself and SM1 takes the same words.

## CS1: what does the counter's product box say for one letter?
- `add_order.php`, `assets/js/add_order.js`. With one letter typed the list under the box says "Type one more letter"; a barcode or a code read by the scanner works as today. Nothing else on the screen changes.
- Test: Node, beside `tests/add_order_cash_test.php`.

## What do the three steps keep?
- No schema change and no change to what an address is offered: words, help and marks only.
- New texts through `lang()` and `php tools/tr_add.php`; each opens its screen on a sandbox, wide and phone, and fills the PR's "Screen check"; what it meets on the screen it fixes.
