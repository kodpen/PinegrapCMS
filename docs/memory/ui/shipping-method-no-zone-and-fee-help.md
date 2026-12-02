---
name: shipping-method-no-zone-and-fee-help
description: Shipping methods: a method with no zone is marked No zone on the form, after a save and on the list; the fee, Skip the first item and Protected help lines (#12874)
---

## Why mark a method with no zone?
- Checkout finds methods through `shipping_methods_zones_xref`: a method with no zone is offered to no address, and the shopper reads "We cannot ship to this address". Create Shipping Method saved one in silence (third panel tour, 2026-12-02).
- It warns and never refuses: a method being prepared is saved as before.

## Where is it shown?
- Form: under Allowed Zones a `No zone` amber pill and "No zone is chosen: this method is offered to no address." (`pg_shipping_method_zone_warning()`, `#allowed_zones_warning`). Always drawn, `d-none` while a zone is chosen; an inline jQuery `change` listener on `#allowed_zones` toggles it. On a site with no zone at all it adds the link "Create a zone" (`add_zone.php`).
- After a save: `add_shipping_method.php` and `edit_shipping_method.php` leave `pg_shipping_method_no_zone_notice()` as a warning on the `view_shipping_methods` liveform, after the save, from the links stored (`pg_shipping_method_stored_zone_ids()`), not the posted ids (#12937); the list prints `get_warnings()` and calls `remove_form()`, so it shows once.
- List: a `No zone` amber pill on a line of its own under the name (`pg_shipping_method_list_cells()`), as the state word. A link to a zone that is gone is no zone: `pg_shipping_method_list_zones()` joins `zones`, and `pg_shipping_method_save_zones()` links only a zone that exists (a form opened before a zone was deleted posted its id; #12937). After the name on the same line it was cut with a long name; before it, the list driver cut the name to an ellipsis (rows are one line from 768 px).

## What do the fee help lines say?
- `pg_shipping_method_fee_help()`, from `update_shipping_cost_for_ship_to()` in `shipping.php` (`shipping-rate-paths.md`): Base Rate once for each delivery address; each weight rate × the product's weight points × quantity; Item Rate × quantity; only lines without free shipping. Under the card one line gives the whole sum: the zone's rates of the same name and each product's extra shipping cost on top, the real-time rate when on, a shipping offer can lower it.
- The switch reads "Skip the first item" (Turkish "İlk ürünü sayma"; it was "Don't apply to first item"): for each delivery address, one unit of its first line without free shipping, in cart order, is left out of that method rate; the zone's rates are never reduced. Its help said "the first item in the cart" until #12937.
- Protected: offered only to signed-in users with a Manager role or above, also while logged in as a customer (`get_protected_shipping_method_filter()`).
- The zone form reuses this wording: a zone's fee is added to the method's rate of the same name (`zone-no-country-and-fee-help.md`).
- `tests/shipping_method_form_test.php` pins the sum's lines in `shipping.php`: a change to the sum fails it, and the help is rewritten with it.

## What else was fixed?
- The list's Name and Message cells carry only a `max-width` (#12937): a fixed `min-width` of 12rem and 15rem was wider than a phone card's value column, so at 390 px the message ran past the card and was cut.
- The shipping methods list's headings are whole: "Primary Weight Rate", "Secondary Weight Rate" (`pg_shipping_method_list_columns()`, the sort menu).
- The Turkish starter's "ABC Kargo" had Start Time `0000-00-00`; the edit screen shows a zero date empty and refuses to save it, so the method could not be edited without typing one. The dump has `2017-01-01 00:00:00`, as the other methods; installed sites keep theirs.

Related: docs/memory/ui/shipping-method-shared-form.md, docs/memory/commerce/shipping-rate-paths.md, docs/memory/commerce/shipping-panel-terms.md
