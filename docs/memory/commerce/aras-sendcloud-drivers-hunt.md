---
name: aras-sendcloud-drivers-hunt
description: Bug hunt of the Aras Kargo and Sendcloud label drivers (2026-12-20, #17120): three faults fixed, what was read clean, what was left
module: shipping
---

## Which area was hunted?
- `includes/shipping/aras.php` and `includes/shipping/sendcloud.php` whole, except the Sendcloud webhook reader (`carrier-webhook-hunt.md`) and pickup (`shipment-label-pickup-drivers.md`). Held against Sendcloud's public OpenAPI files of the Shipments and Returns APIs v3 (read 2026-12-20). Tests: `tests/carrier_label_aras_test.php`, `tests/carrier_label_sendcloud_test.php`.

## What was fixed?
- Aras: a phone typed `+90 0532 …` went as 13 digits, a field with two numbers as their digits joined. Now `0` + ten digits, the first Turkish number of the field (`carrier-label-aras.md`).
- Sendcloud: Cancel of a shipment already cancelled at Sendcloud (its panel, an earlier request) answered 409 and the store's label stayed active for good. Now a 409 reads the shipment; a parcel `CANCELLED` is done (`carrier-label-sendcloud.md`).
- Sendcloud: a return to a sender address with a company and no contact name was refused (`to_address.name` is required). Now the company stands in (`carrier-label-sendcloud-returns.md`).

## What was read clean?
- Aras: envelope escaping (`&`, `<`, quotes, control characters, invalid UTF-8), the answer parser (no DOCTYPE, no network), the integration code, SetOrder's order of fields, kg and desi rounded up, GetArasBarcode's number and label, CancelDispatch, GetAddressList, GetCargoInfo's latest row, status words, Turkish time and the .NET midnight date; the password only in the envelope.
- Sendcloud: announce body and units, the inline label, `ANNOUNCEMENT_FAILED` on a 2xx, test mode's letter, sender id, route and customs (minor units /100, HS code length), state code, option pick, returns announce and cancel, tracking, error texts, keys only in the header.

## What was left?
- Aras never collects cash on delivery (`IsCod` 0): a COD order ships as paid. Issue #17119, needs a decision.
- Aras status words beyond "teslim edildi", "dağıtımda" and "iade" are unpublished: a parcel out for delivery under another word reads as in transit.
- A GetArasBarcode answer lost to the network still cancels the registration and says the account may not be set up for sender labels.

Related: docs/memory/commerce/carrier-label-aras.md, docs/memory/commerce/carrier-label-sendcloud.md, docs/memory/workflow/bug-hunt.md
