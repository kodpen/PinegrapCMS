---
name: bug-hunt-areas-kargonomi-driver
description: Bug hunt of the Kargonomi label driver (2026-12-05, #13670): four faults fixed, what was read clean, what was left
module: shipping
---

## Which area was hunted?
- `includes/shipping/kargonomi.php` whole: draft, offers, confirmation, the carrier's number, label, cancel, track, webhook reader, province and district lookup (`commerce/carrier-label-kargonomi.md`). Tests: `tests/carrier_label_kargonomi_test.php`.

## What was fixed?
- Province: the shipped states table writes Afyon (and old addresses İçel, Maraş, Urfa); Kargonomi's list writes Afyonkarahisar, Mersin. Every label there stopped at "Kargonomi does not know the province". Now matched by name, else by plate code (`pg_label_kargonomi_state_id()`).
- District: the fold kept spaces and â, î, û, so Eyüp Sultan or Kâhta was not found (EYÜPSULTAN, KAHTA). Only letters and digits are compared now.
- Label: a barcode answer that is a JSON string of base64 was read as no PDF, so print always said no label yet.
- create() read `webservice_order_failed` case-sensitively while track() does not: a capitalised failure was polled five times and told as unclear.

## What was read clean?
- Refusals before a call (return, abroad, name, address, phone), the draft body and desi, the offer choice (an asked carrier without a price fails, by design), price text and the confirmed price, the confirmation's unclear cases, the discard, the number's shape, carrier slugs, status and time mapping, cancel, track's not-scanned answer, the webhook reader and signature check.

## What was left?
- A cancelled or cancelling shipment reads as `exception`: there is no cancelled shipment status (`pg_shipment_statuses()`).
- A district typed "Merkez" or under its pre-2013 name is not mapped: the list's names are unknown until the first live call.
- The answers of /states, /cities, the barcode and the confirmation are still unverified (no test mode).
