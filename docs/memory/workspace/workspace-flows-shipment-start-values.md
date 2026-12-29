---
name: workspace-flows-shipment-start-values
description: Values a flow started by "Order shipped" or "Order delivered" gives its e-mail: tracking, recipient_names and still_to_come (not in webhooks), ^^tracking_numbers^^; shipments with no number
module: events, campaign_profile_flow, order_ship_mark
---

## What does a shipment's start box give?
- `order.shipped` and `order.delivered`: the order, `tracking_numbers_text`, `carrier_name`, `tracking_url`, `recipient_names` ("Recipient names (order to several addresses)"), `still_to_come` ("Still to come (what has not been sent yet)"); `order.delivered` also `delivery_date`. One list for all readers: `ws_flow_event_outputs()` (`includes/workspace/flow_anchors.php`).
- `recipient_names` follows the campaign's rule by the same function, `pg_shipment_recipient_names()`: empty for an order with one address ([[commerce/shipment-mail-recipient-names]]). `still_to_come`: `pg_shipment_still_to_come()`, worded when the event is kept ([[commerce/shipment-mail-still-to-come]]).

## Why does a webhook not carry `recipient_names` and `still_to_come`?
- A webhook's shipment body names no person (`ship_to_id` tells the address; the receiver reads the rest with its own right), and the values are only for a text (it may name a person too). `pg_event_workspace_payload()` (`includes/fn/events.php`) adds them to the copy the Workspace keeps, whoever sends the event.
- The names may stay in that row (`ws_events_in`): erasing the person empties it by their orders, a taken row goes after 7 days, nothing prints its payload, and a run gets the value only while the flow's owner may see orders.

## How are the campaign's words written in a flow's e-mail?
- `[[For: ^^recipient_names^^||]]` behaves as in a campaign: `replace_variables()` drops the line when the value is empty. So does a run whose event was kept before the value existed.
- `^^tracking_numbers^^` is a campaign's name for `tracking_numbers_text`: the event's `tracking_numbers` is a list, or absent. `ws_flow_mail_start_fields()` fills both names, and `pg_profile_flow_fields_missing()` counts it as filled.

## Which "Order Shipped" profile turns into a flow?
- One with a new installation's text can, in every language ([[commerce/new-site-shipping-mail]]).
- A new installation's own row is still not converted by itself: the installer marks the conversion before it adds the row, and a profile above the mark's highest id stays ([[core/campaign-profile-flow-switch]]).
- One that uses `^^pickup_place^^` stays: no start gives the pickup place.

## What of an address shipped without a tracking number? (#20288)
- The start box of "When an order is shipped" has "Also when no tracking number is entered": `untracked` in its config and rule, kept only when on. On in a flow made from a profile, in a quick flow and when the event is picked on the canvas; a box without the key hears a recorded number alone, as before.
- The box says "tracked or not" or "only when tracked" (`trackingNote()` in `workspace_flow.js`), and so do the flow list and the conversion's dry run..
- `update_order()` records such an address with `pg_event_record()` alone, its payload marked `untracked` (`pg_order_ship_flows_only()`): no webhook, SMS or WhatsApp. Only start boxes hear it (`ws_events_untracked()`): no waiting box, leave rule or watched channel.
- Not for a marketplace order, whose customer the campaign does not write to either.
- A save with a number and the mark starts the flow once. A number entered later starts it again, as the campaign's e-mail goes again.
- GET /workspace/flow-choices says `untracked` for the event; flow-kinds lists the setting, else a patch could not set it (`ws_flow_ai_setting_keys()`).

## Where does it differ from the campaign?
- A shipment recorded with the e-mail kept back: [[workspace/workspace-flows-shipment-untold]].
- One event per address: two addresses shipped in one save give two e-mails; a profile sends one that names both.
- Tests: `tests/workspace_flow_shipment_start_values_test.php`, `tests/workspace_flow_shipment_untracked_test.php`, `tests/order_ship_mark_test.php`.
