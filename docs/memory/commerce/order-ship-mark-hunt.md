---
name: order-ship-mark-hunt
description: Bug hunt of View Order's "Mark as shipped" for one address (#16440): label parcel and second address fixed, carrier select kept, numbers once; what read clean, what was left
module: order_ship_mark
---

## Which area was hunted?
- `includes/fn/order_ship_mark.php`, its doors: View Order's shipment card and post branch (`view_order.php`), the Workspace `ship` change (`change_order_ship.php`, through `pg_order_ship_mark_read()`), the bulk skip in `edit_orders.php`, and what they reach in `update_order()` and `pg_shipment_record()` (#16440). Start file: `order-mark-shipped.md`.

## What was fixed?
- A carrier label records its parcel silently (`source` carrier: no ship date, no lines shipped, no e-mail). The order then counted as "has a tracking number": the card drew no "Mark as shipped" and Mark Shipped Selected skipped the order as already shipped, so the customer was never told. Now only a parcel the customer was told of counts (`pg_order_ship_mark_has_told()`).
- A number on one address hid the button of every other address of the order (the check read the whole order). The card now reads its own address; the bulk action still reads the order.
- The mark sent the card's numbers without the carrier picked in each parcel's select, so a carrier changed just before pressing it was lost (Save keeps it). The mark sends it as Save does.
- A number typed twice (or in other case) was named twice in `order.shipped` and the text message; `pg_order_opened_numbers()` keeps each once, first spelling.

## What read clean?
- Gate and token (the screen's `validate_token_field()`), a fresh read before the write ("This shipment can no longer be marked shipped."), cancelled refused in `update_order()`, marking twice refused (lines shipped in full), `remove_form()` before the notice, the hidden default submit for Return.
- The e-mail line: ready, none with "Set it up", nothing for a flow or a marketplace order; the address the mailer picks (contact's, else billing); merge fields read only the marked address's parcels.
- Long numbers are cut to 100 by `pg_shipment_number_clean()`, as Save; Turkish letters stored as typed. Sandbox: two-address order with a label parcel, mark at 1440/390, light/dark.

## What was left?
- An unpaid order can be marked shipped (product decision, as in `shipping-bulk-import-hunt.md`).
- The card promises the e-mail when the profile's purpose is commercial and the contact opted out; the mailer skips such a contact. Shipping profiles are transactional by default; not met in practice.
- A mark with no number sends the e-mail but no `order.shipped` webhook, SMS or WhatsApp: those need a number (`update_order()` by design). A flow hears it when its start box asks for it ([[workspace/workspace-flows-shipment-start-values]]).
- A ShipWorks parcel still counts as told (#3443: ShipWorks mails nobody, but marking it would mail late).
