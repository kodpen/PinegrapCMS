---
name: geliver-basitkargo-drivers-hunt
description: Bug hunt of the Geliver and Basit Kargo label drivers (2026-12-19): the Basit Kargo address limit of 200 characters, what read clean against both public references, what was left
module: shipping
---

## Which area was hunted?
- `includes/shipping/geliver.php` and `includes/shipping/basitkargo.php` whole, except the webhook readers (`carrier-webhook-hunt.md`) and the shared layer (`carrier-api-hunt.md`, `shipment-labels-hunt.md`). Both were held against the public references fetched that day (docs.geliver.io `llms-full.txt`, basitkargo.com/api). Tests: `tests/carrier_label_geliver_test.php`, `tests/carrier_label_basitkargo_test.php`.

## What was fixed?
- Basit Kargo: an address (lines 1 and 2 joined) over 200 characters was refused on every create; its order rule takes 11 to 200. Now the shop is told before the call (`carrier-label-basitkargo-body.md`).

## What was read clean?
- Geliver: the shipment body (phone +90 and ten digits, plate as `cityCode`, district first, sizes cm/kg without trailing zeros, order total minor units / 100, TRY as TL), the offer pick and the asked service (refused, never another service bought), the offer wait, the purchase and its unclear cases, the read-again for the barcode, the label host check, cancel, track and its status map, rate quotes (rounded, not cut), the token test.
- Basit Kargo: the order body (ten-digit phone, lira-only total, handler check), the Idempotency-Key with the 409, lost-answer and 429 retries as the reference's Güvenli Tekrar describes, the SVG label read, cancel (barcode back to a NEW order, then delete; an already cancelled barcode is a success there), the status list (all ten of the reference's codes mapped), times in Turkish time.
- The order screen's buttons show a driver's `error` escaped; an unclear answer has its own sentence (`shipment_label.php`, `pg_shipment_label_open()`).

## What was left?
- Geliver's cash on delivery (`PTT_KAPIDA_ODEME` and the other collecting offers) was left here; it is supported since the owner's decision 4316 and PR #16918 (`carrier-label-geliver-cod.md`).
- Basit Kargo neither sends cash on delivery (`collect`); every order goes as PAID.
- Geliver documents no text limits; Basit Kargo's client name needs 3 characters and the address at least 11, which cannot be made up by the driver.
- A Basit Kargo order deleted in its own panel answers 404 to cancel, so the store's label stays active; a 404 is not read as cancelled because a token of another account answers the same.

Related: docs/memory/commerce/carrier-label-geliver.md, docs/memory/commerce/carrier-label-basitkargo.md, docs/memory/workflow/bug-hunt.md
