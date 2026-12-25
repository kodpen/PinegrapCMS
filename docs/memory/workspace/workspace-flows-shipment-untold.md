---
name: workspace-flows-shipment-untold
description: A shipment recorded with the e-mail kept back (import, API notify, ShipWorks) starts no flow made from an "Order Shipped" profile; who still hears it (#20315, PR #20324)
module: events, order_ship_mark, campaign_profile_flow, shipping
---

## What went wrong? (#20315)
- Import Tracking Numbers with "Send the shipping e-mail" off, or POST /orders/{id}/ship without `notify`, mailed the customer all the same once the "Order Shipped" profile had become a flow: `order.shipped` is announced for every new number, and the flow starts on the event.

## What happens now?
- `order.shipped` is still announced for every new number. Where the save keeps the e-mail back (`pg_order_ship_untold()`), the Workspace's kept copy alone carries `untold`: the option `kept` of `pg_announce()`. A webhook's body and the API's answer are unchanged.
- `ws_events_rule_matches()` does not start a flow whose start box carries on a profile (`profile_id`) for such an event (`ws_events_untold()`).
- A flow drawn by hand, a waiting box, a leave rule and a watched channel hear it as before. A hand-drawn flow that mails the customer therefore still does so; this is known: its owner chose the event, not the profile's rule.

## Who keeps the e-mail back?
- Import Tracking Numbers with the switch off; the API without `notify`; a proposed change that only sets tracking numbers; a number corrected on the order screen after the goods arrived.
- ShipWorks always (`shipworks.php`): it never mailed the customer. Its shipment update ended in a server error until #20324 (`shipping_import.php` was not loaded).
- An order whose marketplace tells its buyer. `mp_order_apply_tracking()` announces its number without the mark: a converted flow starts, but its e-mail box sends nothing for such an order.
- "Mark as shipped" (order screen, orders list, proposed change) and a new number typed on the order screen mail, so they carry no mark.

## And "Order Delivered"?
- The same mark: `pg_shipment_delivered()` sets it when its `notify` is off (the API without `notify`, an order whose marketplace tells its buyer: its poll, a carrier's tracking, the order screen), so a flow made from an "Order Delivered" profile does not start.

## Test
- `tests/workspace_flow_shipment_untold_test.php`.
