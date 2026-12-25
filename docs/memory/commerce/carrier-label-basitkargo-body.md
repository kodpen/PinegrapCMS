---
name: carrier-label-basitkargo-body
description: What the Basit Kargo driver puts in a create's order body: content, packages, the client (city, town, ten-digit phone), the order total in lira only, sender address and brand
module: shipping
---

## What does the order body hold?
- `pg_label_basitkargo_order_body()` (`includes/shipping/basitkargo.php`, pure), sent by `POST /v2/order/barcode` (`carrier-label-basitkargo.md`).
- `type` OUTGOING, INCOMING for a return; `handlerCode` = shipment `service`, else the account's `handler` (letters and `_` only, else ECONOMIC).
- `content`: name "Order N" (translated), `code` = order number, `items` (title, quantity ≥ 1; untitled left out), one package: height, width, depth (= length) in cm, weight in kg to three places.
- `orderPaymentType` OTHER, `orderPaymentStatus` PAID; `addressId` and `brandId` only when the account has them.

## How is the client filled?
- `city` = the recipient's `state` (province), `town` = `district`, else `city` (#3654, `tr-district-carriers.md`), `address` = address 1 and 2, whole; empty fields are left out.
- Its order rule takes an address of 11 to 200 characters ("Adres Çok Kısa" / "Adres Çok Uzun", the reference's Adres Doğrulama). A longer one is refused before the call with a sentence naming the limit, never cut: a cut one loses the door number.
- `phone`: Basit Kargo's order rule asks for ten digits once all but digits are taken out. `pg_label_basitkargo_phone()` drops +90, 0090 or a leading 0 of a Turkish number (first digit 2-5 or 8); another shape goes as typed, so Basit Kargo's refusal names it (#13700). Before it, a number typed +90 505 … or 0505 … was refused on every create.
- Its rule also asks for a name of at least three characters; the driver sends the name as entered, with the company after it ([[carrier-label-recipient-company]]).

## Which total is sent?
- `orderTotal` is in lira (the reference) and feeds Basit Kargo's order-total rules and reports: the order total in minor units / 100, only when the shipment's currency is TRY or empty. An order in another currency sends none (#13700); before it, a euro amount went as lira.

## Where is it tested?
- `tests/carrier_label_basitkargo_test.php`: the create test reads the whole body; `..._phone_is_ten_digits`, `..._order_total_is_lira_only`, `..._long_address_is_refused_before_a_call`.
