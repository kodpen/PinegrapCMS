---
name: bug-hunt-areas-store-lookups-offers-api
description: Bug hunt of the store lookup endpoints and the offer create API (2026-12-05): what was fixed, what read clean, what was left
---

## Which area and files?
- The External API's store lookups (arrival dates, ship date adjustments, verified addresses, referral sources) and POST /offers with its duplicate: `includes/api/resources/store_lookups.php`, `includes/api/resources/offers_create.php`, tests `tests/api_store_lookups_test.php`, `tests/api_offers_create_test.php`.
- Hunted in PR #13575 `[iş] Bug hunt: Store lookups and offers create API`.

## What was fixed?
- A referral source whose name another source has answered 409 with `field` `code`; the field is now the one that clashes (`api_store_referral_source_taken_field()`).
- `upsell.enabled` sent as "off", "no" or "disabled" turned the upsell on (`!empty()`); it is read as the router reads a bool now, anything else is 422. A list or object as `upsell.message` / `button_label` was saved as the word "Array"; now 422.
- A shipping cut-off's `shipping_method_id` "5.0" beside 5 passed as a second method and both rows were stored; "5abc" was read as 5. A sent id must be a whole number (`api_store_arrival_date_cutoff_method_id()`).
- A cut-off's `date_and_time` in the site's own order (05-12-2026 10:00) was read by the site's day/month setting; a sent one must be YYYY-MM-DDTHH:MM, as the dates must be YYYY-MM-DD (`api_store_arrival_date_cutoff_moment_is_iso()`).

## What read clean?
- Partial updates laying the sent fields over the stored row, the stored cut-offs checked against new dates, the plain-text description, default switching, check-before-dry-run-stop order, verified address cursor paging, ship date adjustment refusal order and 409, referral source case-blind clash check.
- Offer body reading: whole numbers, unit choice, tiers, unknown keys, missing references, editor error mapping, key code 409, duplicate base and dates.
