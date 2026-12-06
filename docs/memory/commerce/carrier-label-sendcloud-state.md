---
name: carrier-label-sendcloud-state
description: Sendcloud recipient state_province_code: an ISO 3166-2 code built from the address's state in AU BR CA IT MX US, a full code kept, a name left out
module: carrier_labels
---

## What state does a Sendcloud parcel carry?
- `state_province_code` from `pg_label_sendcloud_state_code($country, $state_code, $state)`: the shipment's `state_code`, else the `state` kept with the address (`ship_tos.state`).
- A full ISO 3166-2 code of the address's own country (`IT-RM`) is sent as it is; one of another country is left out.
- In AU, BR, CA, IT, MX and US a short code (`CA`, `RM`, 1–3 letters or digits) gets the country put before it (`US-CA`). Elsewhere a short code is left out, so a stray value cannot start a refusal; a name is always left out.

## Why?
- The shipment gives a `state_code` only for Turkey, and the driver sent only `XX-YYY` values, so parcels to the US, Canada, Australia, Italy, Mexico and Brazil went without a state; Sendcloud's reference says the field is required for certain countries.

## How is it pinned?
- `test_carrier_label_sendcloud_recipient_state_is_sent_as_iso_code` in `tests/carrier_label_sendcloud_test.php`.

Related: docs/memory/commerce/carrier-label-sendcloud.md
