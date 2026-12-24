---
name: workspace-flows-shipment-start-values
description: Values a flow started by "Order shipped" or "Order delivered" gives its e-mail: tracking, recipient_names (not in webhooks), ^^tracking_numbers^^; which shipping profile converts
module: events, campaign_profile_flow
---

## What does a shipment's start box give?
- `order.shipped` and `order.delivered`: the order, `tracking_numbers_text`, `carrier_name`, `tracking_url`, `recipient_names` ("Recipient names (order to several addresses)"); `order.delivered` also `delivery_date`. One list, `ws_flow_event_outputs()` (`includes/workspace/flow_anchors.php`): the canvas, the conditions, the API and the assistants all read it.
- `recipient_names` follows the campaign's rule by the same function, `pg_shipment_recipient_names()`: empty for an order with one address ([[commerce/shipment-mail-recipient-names]]).

## Why does a webhook not carry `recipient_names`?
- A webhook's shipment body names no person (`ship_to_id` tells the address; the receiver reads the rest with its own right), and the value is only for a text. `pg_event_workspace_payload()` (`includes/fn/events.php`) adds it to the copy the Workspace keeps, for every sender of the two events: the order screen, ShipWorks, a marketplace, a delivery.

## How are the campaign's words written in a flow's e-mail?
- `[[For: ^^recipient_names^^||]]` behaves as in a campaign: `replace_variables()` drops the line when the value is empty. A run whose event was kept before the value existed has it empty too, as every declared output is filled.
- `^^tracking_numbers^^` is a campaign's name for `tracking_numbers_text`: the event's `tracking_numbers` is a list, or absent. `ws_flow_mail_start_fields()` fills both names, and `pg_profile_flow_fields_missing()` counts it as filled. It is not offered twice in "Add value".

## Which "Order Shipped" profile turns into a flow?
- One with a new installation's text can, in every language ([[commerce/new-site-shipping-mail]]): every `^^field^^` in it has a value.
- A new installation's own row is still not converted by itself: the installer marks the conversion before it adds the row, and a profile above the mark's highest id stays ([[core/campaign-profile-flow-switch]]).
- One that uses `^^pickup_place^^` stays: no start gives the pickup place.

## What does the flow not hear?
- An address marked shipped with no tracking number: `update_order()` announces `order.shipped` for a new number only, while a profile's e-mail goes for every mark ([[commerce/order-ship-mark-hunt]]). A converted profile sends nothing for it.
- One event per address: an order's two addresses shipped in one save give two e-mails, each naming its own recipient; a profile sends one that names both.
- Tests: `tests/workspace_flow_shipment_start_values_test.php`.
