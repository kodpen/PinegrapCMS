---
name: carrier-webhook-retired-keys
description: Carrier webhook keys dropped at a switch-off or Disconnect, or replaced for newly typed keys, are remembered (last 5), so an old address still posting gets 403 off instead of a firewall offence
module: carrier_webhook
---

## What happens to the key when a label driver is switched off?
- `pg_carrier_webhook_sync()` drops `webhook_id` and `webhook_key` from the driver's sealed secrets (switch-off on the Shipping card, or Disconnect on its Connections page), so the old address is refused (`carrier-webhook.md`).
- The dropped key joins `webhook_retired`, the last 5 dropped keys, space-separated, in the same sealed secrets (`pg_carrier_webhook_dropped()`, pure). No schema.

## Do newly typed keys keep the address?
- No, when they replace a registered webhook (Save on the driver's Connections page with new keys, `webhook_id` stored): the old webhook is removed with the new keys, which cannot reach another account's, so the registration takes a new key and the old one is retired (`pg_carrier_webhook_next_key()`, pure). Before, the old account's webhook kept posting the same address, signed with a secret no longer stored (Sendcloud, Kargonomi): a 401 `wrong_signature` offence per message.
- A key without a `webhook_id` (a failed registration, its address perhaps added by hand) stays.

## What does an old address get once a new key exists?
- 403 `{status: off}`, with no firewall offence (`pg_carrier_webhook_key_retired()`, `hash_equals` per key). Any other wrong key is still 401 `wrong_key` with an offence.

## Why?
- A webhook can keep posting an old address: a removal at the service that failed ("could not remove the status webhook… Remove it in its panel"), or a by-hand address (Basit Kargo) left in the service's panel after the driver was switched off and on again.
- Before, each of its posts was a wrong key, an offence of 5; the firewall's auto ban (5 in 10 minutes) then banned the service's sending address for an hour, which refused its messages to the new address as well. Fixed in the carrier webhook bug hunt (#13428).

## How is it tested?
- `tests/carrier_webhook_test.php`: `test_carrier_webhook_switched_off_address_stays_refused_without_an_offence`, `test_carrier_webhook_new_keys_register_under_a_new_address`.
