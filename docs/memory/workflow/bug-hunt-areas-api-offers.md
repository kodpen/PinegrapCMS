---
name: bug-hunt-areas-api-offers
description: Bug hunt of the External API offer read and update (2026-12-05): what was fixed, what read clean, what became an issue
---

## Which area and files?
- GET /offers, GET /offers/{id}, POST/PATCH /offers/{id} and the delete: `includes/api/resources/offers.php`, the `offers.get` row in `includes/api/schema.php`, test `tests/api_offers_read_test.php` (new). POST /offers was hunted before (`bug-hunt-areas-store-lookups-offers-api.md`).
- Hunted in PR #13659 `[iş] Bug hunt: External API offers`.

## What was fixed?
- A product or product group in the catalogue's Recycle Bin was answered in an offer's conditions and results with its names, like a live one, while the offer editor flags it; the product and group refs now carry `recycled` (`api_offer_row_recycled()`, `api_offer_lookup_select()`). A deleted one still has its names null.
- GET /offers/{id} declares `conditions` and `actions` as bare objects, and its text named none of the types or their fields; the route's `details` now lists each type and field, and a test keeps every type the presenter answers named there.

## What read clean?
- The `status` filter against `_pg_offer_status()` and the checkout's own date test, cursor paging on timestamp and id, the count without the cursor, the open end shown as `end_date` null.
- The update: dates checked as the editor checks them, an empty or null `end_date` as the open end, the start/end order with one stored date, the check-before-dry-run order, audit, log line, `offer.updated`, translation on save. The delete's 409 for a running offer.

## What became an issue?
- #13666: POST /offers refuses the `contact_group` condition GET answers with (`offers_create.php`, outside this area).
