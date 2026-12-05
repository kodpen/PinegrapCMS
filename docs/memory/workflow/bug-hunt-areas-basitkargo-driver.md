---
name: bug-hunt-areas-basitkargo-driver
description: The Basit Kargo label driver bug hunt (2026-12-05, #13700): create, SVG label, rate limit, cancel, track; five faults fixed against the public reference, what was read clean and what was left
---

## Which area was hunted?
- `includes/shipping/basitkargo.php` whole (create, label, cancel, track, test, the transport, the rate window, the 429 and lost-answer asks, the order body, the webhook reader) and its tests, read against the public reference https://basitkargo.com/api.
- Not changed: `includes/fn/carrier_webhook.php` and `includes/shipping/geliver.php` (other hunts held them).

## What was fixed?
- Trace times without a zone were read in the site's zone: on a UTC site `status_at` lay three hours ahead. Now Turkish time (`pg_label_basitkargo_time()`).
- The phone went as typed; Basit Kargo asks for ten digits, so +90 … or 0 … numbers were refused (`pg_label_basitkargo_phone()`, `commerce/carrier-label-basitkargo-body.md`).
- A timeout followed by a 409 (still being made) was unclear at once; now asked again after 5 s, as the reference advises.
- A 429 to the second ask after a lost create answer was a plain refusal, though the first ask may have opened the order: now unclear.
- `orderTotal` (lira) carried an order's amount in any currency; now only for TRY or no currency.

## What was read clean?
- The rate window, Retry-After (seconds or a date; a decimal value only shortens the wait to 1 s), the idempotency key and its reuse, the SVG read and check, cancel's order of calls (barcode, then the order; a delete failure after a cancelled barcode only logged), the status table (all ten statuses of the reference are mapped), the handler codes (no digits in any), the webhook reader.

## What was left, and why?
- Cancel of an order Basit Kargo no longer has (404 on `GET /v2/order/{id}`, e.g. deleted in its panel) is a refusal, so the store's label cannot be cancelled. Whether a 404 counts as cancelled is a behaviour choice; no issue opened, as no merchant met it yet.
- After ten minutes a 409 also carries the order id (the reference); its body shape is not documented, so it stays unclear.
- A recipient name under three characters and a parcel of 0 kg are refused by Basit Kargo with its own message; the driver does not check them first.
