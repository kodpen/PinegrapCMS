---
name: carrier-label-sendcloud
description: Sendcloud label driver (2026.11.0, #3226), Europe: API v3 announce with the label inline, test mode as an unstamped letter, sender address id, customs once filled, cancel, tracking
---

## What is the driver?
- `includes/shipping/sendcloud.php`, key `sendcloud` in `pg_label_builtin_drivers()`, the second international driver after Shippo (#3124, `carrier-label-shippo.md`). Built from the public reference https://sendcloud.dev, API v3 only (v2 is closed to new users): base `https://panel.sendcloud.sc/api/v3`, HTTP Basic with the public and secret keys. Contract: `carrier-label-drivers.md`.
- Fields: `public_key`, `secret_key` (both secret, required), `mode` (test default, live), `sender_address` (a sender address id; empty = the first of `GET /addresses/sender-addresses`), `service` (a shipping option code such as `postnl:standard`; empty = cheapest), `label_format` (pdf, zpl).
- Test mode: no sandbox exists; every parcel ships as `sendcloud:letter` ("Unstamped letter"), a free real label no carrier takes. The service is then ignored.

## What do the operations call?
- create: reads the sender address (its country), checks the route (`pg_label_sendcloud_route_error()`: sender in AT BE DE ES FR GB IT NL; a customs route only with the customs block filled, `carrier-label-sendcloud-customs.md`), then without a code `POST /shipping-options` (`calculate_quotes`) and takes the cheapest option needing no service point and no export documents, never the letter (`pg_label_sendcloud_option_pick()`). `POST /shipments/announce` (synchronous, `from_address.sender_address_id`, parcel cm/kg, dimensions only when all three sides are known, `order_number`, `total_order_price`, `label_details` PDF 72 dpi or ZPL 203).
- The answer: reference = shipment `id`, tracking number and `tracking_url` of the first parcel, the label from `parcels[0].label_file` (base64; left out of the log), else `GET /parcels/{id}/documents/label`; a failed label does not fail create. An `ANNOUNCEMENT_FAILED` answer (HTTP 200 with `errors`) is a plain failure: Sendcloud does not charge it.
- label: `GET /shipments/{id}` for the parcel id, then the document with `Accept: application/pdf|zpl`(PDF `paper_size=A6`, upper case). A native carrier ZPL cannot be had as PDF later; the check of the document refuses it. ZPL is converted by Sendcloud itself, never by an outside service.
- cancel: `POST /shipments/{id}/cancel`; 200 cancelled and 202 queued (watched 14 days) are done. A 409 reads the shipment: a parcel already `CANCELLED` there (cancelled in the Sendcloud panel or before) is done too; any other 409 (delivered, 42 days) refuses (`aras-sendcloud-drivers-hunt.md`).
- track: `GET /shipments/{id}` for the number, then `GET /parcels/tracking/{number}`; the latest event with a phase or exception (`pg_label_sendcloud_latest_event()`), its `phase` (`pg_label_sendcloud_status()`; in_delivery is out_for_delivery, delivery_forced delivered) or, with phase `none`, its `exception` (returned_sender returned, delays in_transit, the rest exception, unknown a plain failure).
- test: the sender address list; account = the address's company, city and country.

- Pickup (#3496): `shipment-label-pickup-drivers.md`.
- Recipient state: `carrier-label-sendcloud-state.md`.
- Customer returns go through the Returns API (#3409): `carrier-label-sendcloud-returns.md`.
- Webhook (#3431): `carrier-webhook-drivers.md`.

## Which failures are unclear?
- Only the announce and the cancel: no answer after the request went out, or a 5xx. Pricing and reads are plain.

## Which carriers reach the row?
- `pg_label_sendcloud_carrier()`: dpd and dpd_* dpd, dhl_de and dhl_express dhl, deutsche_post, ups, fedex, royal_mail. Plain `dhl` (DHL Parcel Benelux), PostNL, bpost, GLS, Colissimo and others stay '' (the method decides); the row still gets Sendcloud's tracking link. None added to `pg_shipping_carriers()`: their sites refused cloud fetches.

## What is unverified?
- No live call yet. Unverified: the webhook's status ids and time units, the sender address order (the first is the default). Tests: `tests/carrier_label_sendcloud_test.php`, `tests/fixtures/sendcloud/`.
