---
name: bug-hunt-areas-geliver-driver
description: The Geliver label driver bug hunt (2026-12-05, #13699): four faults fixed, what was read clean against the public reference, what was left
module: shipment_labels
---

## Which area was hunted?
- `includes/shipping/geliver.php` whole: the two-step create (open the shipment, wait for offers, accept one), the offer pick, the barcode as tracking number, the PDF label, statuses, cancel, rate, the webhook reader and its register/remove. Checked against the reference (`docs.geliver.io/llms-full.txt`, updated 2026-12-03). Behaviour now: `commerce/carrier-label-geliver.md`.

## What was fixed?
- The recipient phone went as typed (`0532 123 45 67`); Geliver takes only `+905051234567`. Now `pg_label_geliver_phone()`.
- A chosen service offered twice (own contract and Geliver's) bought the first listed and stopped reading offers once one came; the price list quotes the lower. Now the lower, after all offers are in.
- An accepted offer answered without its shipment (as the reference's example) was reported unreadable though bought. Now the shipment is read once more.
- "Geliver made no offer" hid the shipment's `lastErrorCode`/`lastErrorMessage`. Now named in brackets.

## What was read clean?
- The request and answer reading, refusal text, unclear rules (5xx, non-JSON, no answer after sending), the offers-complete test, the label host check and PDF check, ids as path segments, the status map against the reference's tracking codes, not-scanned, times with nine places of a second, rate quotes, webhook register and remove (404 as removed).

## What was left, and why?
- `order.totalAmount` is sent as lira with decimals; the reference calls it an integer but its SDKs and answers use decimal strings. Unverified, left.
- `PTT_KAPIDA_ODEME` can be chosen while `productPaymentOnDelivery` is always false: cash on delivery is a product decision.
- TRANSIT `package_damaged` maps to in transit, PRE_TRANSIT `pickup_failed` to created: the status map is the driver's design.
- A ZPL label (`labelFileType` ZPL) makes label() answer "no label yet"; the reference has no way to ask for PDF.
- No screen: the driver has none of its own.

Related: docs/memory/commerce/carrier-label-geliver.md, docs/memory/workflow/bug-hunt.md
