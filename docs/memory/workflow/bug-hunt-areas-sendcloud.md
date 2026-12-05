---
name: bug-hunt-areas-sendcloud
description: Sendcloud label driver bug hunt (2026-12-05): label paper size, tracking event choice and recipient state code fixed; read clean against the v3 OpenAPI files; what was left
module: carrier_labels
---

## Which area was hunted?
- `includes/shipping/sendcloud.php` whole: authentication, sender address, routes and customs, shipping options and rates, announce, label download, cancel, returns, tracking, webhook reading and registration, pickups. Checked against Sendcloud's public OpenAPI files of API v3 (`https://sendcloud.dev/.openapi/v3/<name>/openapi.yaml`, names shipments, parcel-tracking, parcel-documents, returns, pickups, shipping-options, sender-addresses, integrations; read 2026-12-05).

## What was fixed?
- The label document was asked with `paper_size=a6`; the reference's values are `A4`, `A5`, `A6`. The announce answer links the label instead of carrying it, so every new PDF label went through that request. Now `A6`.
- track() read the first event of `GET /parcels/tracking/{number}` as the latest. The order is not promised and informative events (no phase) are listed by default; one on top made a parcel in transit or delivered read as not scanned, and the tracking job wrote `created` over its status. Now the event with the latest `event_at` among those with a phase or exception.
- The recipient's `state_province_code` was sent only when already written `XX-YYY`, which the shipment gives only for Turkey: parcels to the US, Canada, Australia, Italy, Mexico and Brazil went without a state and carriers that need it refused. Now the kept state (CA, RM) becomes `US-CA`, `IT-RM` in those countries.

## What was read clean?
- The announce body against `shipment-request-sync-announce` (required fields, string weights and sizes, `label_details` enums, `ship_with.properties`), the cancel answers (200 cancelled, 202 queued, 409), the Returns API body (`ShipWith` flat, numeric weight), the sender address fields, the integrations' GET/PATCH, the pickup statuses.

## What was left?
- No `external_reference_id` is sent: Sendcloud answers 409 with the existing shipment for a repeated one, which would make an unclear announce safe to retry. Left: a behaviour change of the unclear path, not a fault of today's code.
- The sender addresses are read from the first page of 100 only (cursor paging via `Link`); an account with more misses an id on a later page.
- The webhook's `parcel.shipment_uuid` and status ids are still unverified (no public schema of the message).

Related: docs/memory/commerce/carrier-label-sendcloud.md, docs/memory/commerce/carrier-label-track-not-scanned.md
