---
name: bug-hunt-areas-shippo-driver
description: Bug hunt of the Shippo label driver (2026-12-05, #13665): four faults fixed (rate currency, asked service, ZPL reprint, refusal lists), what was read clean, what was left
---

## Which area was hunted?
- `includes/shipping/shippo.php` whole: rates, buying and voiding a label, tracking (poll and webhook), the address and parcel units, customs, pickup. Earlier hunts of the carriers (`bug-hunt-areas-shipping-carriers.md`) and of pickups (`bug-hunt-areas-carrier-pickup.md`) were not repeated. `sendcloud.php` was held by another hunt and not read.

## What was fixed?
- Quotes, the rate bought and the label price read `amount_local`, the recipient's currency: a US shop's rates to Germany came in EUR and checkout dropped them without an EUR exchange rate. Now `amount` (the sender's currency Shippo charges) first.
- An asked service level Shippo did not offer bought the cheapest other service silently; now create() refuses and buys nothing, as Geliver.
- A ZPL label whose download failed at purchase could never be printed: the store asks `pdf` for a row without a format and label() refused it. Now label() gives the format it was made.
- A refusal answered as a list read ": Invalid token."; `__all__` / `non_field_errors` were shown as field names. Now the sentences alone.
- Details: `commerce/carrier-label-shippo-rate-pick.md`.

## What was read clean?
- The HTTP transport and headers, `pg_label_shippo_failure()` (unclear only for a purchase, refund or pickup sent without an answer or a 5xx), the shipment body (sender from the account, recipient, parcel in cm/kg from `pg_shipment_label_parcel()`, numbers without trailing zeros).
- The return flag, customs (route, currency, line totals, contents, incoterm, signer), the settle loop, the purchase and its ERROR / still QUEUED answers, the label host check and download, refund statuses, the status map, not-scanned labels, the webhook read and register/remove, the test call.

## What was seen and left?
- A parcel or customs line under 0.5 g is sent as weight "0"; `pg_shipment_label_parcel()` gives 1 kg only for no weight, and no real product reaches it.
- An unclear purchase whose re-read failed carries no `reference` in its answer; the store keeps no reference of a failed create anyway.
- `pg_label_shippo_carrier()` maps "DHL eCommerce" (US) to `dhl` and "DPD UK" to `dpd`, whose tracking links are the German sites. Left: which carrier links serve them is a product question, not a driver fault.
- Nothing was called live; the fixtures follow the public reference.

Related: docs/memory/commerce/carrier-label-shippo.md, docs/memory/workflow/bug-hunt.md
