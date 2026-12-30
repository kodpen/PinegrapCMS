---
name: connections-keys-not-in-use
description: Connections state "Keys saved, not in use" of a payment service: keys complete, nothing takes payments with them; what the page and the save notice tell to do next
module: payments, connections_screen
---

## When does a payment service show "Keys saved, not in use"?
- Its required keys are all stored, and nothing on its page takes payments with them: a card gateway not chosen (or the "Cards" method off), PayPal Checkout, PayTR, PayPal Express Checkout or Givex switched off. Before, it read "Not connected" beside a "Disconnect" button, and a person who had saved Stripe's keys rightly looked for a fault in them.
- Half the keys stay "Not connected"; one part of a page in use makes the page "Connected" (PayPal's two services; iyzico's cards and Pay with iyzico).
- `pg_payment_connection_uses($page)` lists what a page's keys are for (keys stored, in use, where it is switched on); `pg_payment_uses_state()` turns the list into connected, unused or not_connected (pure).

## Who counts it as connected?
- Nobody: `pg_payment_gateway_ready()`, `pg_payment_driver_ready()`, `pg_payment_connection_ready()` answer whether it takes payments, unchanged. The state `unused` comes from a second reader, the `unused` key of a registry row's `state`, asked only when the first says no.
- The filter and its count put it under "Not connected", as "Off". In a group it stands after the connected rows and is never folded away. Its action is "Manage". The privacy inventory leaves it out.
- iyzico is Connected while Pay with iyzico is on with its keys and another gateway takes the cards: it takes payments then (it read "Not connected").

## What does it tell to do next?
- One line under Status and after "The … keys were saved.", with a link to the card (`pg_payment_use_next_html()`):
  - a card gateway: choose it as the payment gateway in Site Settings › Ecommerce › Payment Methods; with "Cards" off, switch that on too;
  - PayPal Checkout, PayTR, PayPal Express Checkout: switch it on there; Givex: on the Gift cards card. They are ways to pay of their own, never "the payment gateway".

## What of the block on the Payment Methods card?
- `pg_payment_connection_block_html()` still says Connected by the keys alone: it stands beside the choice itself.

Tests: `tests/connections_keys_not_in_use_test.php`.
