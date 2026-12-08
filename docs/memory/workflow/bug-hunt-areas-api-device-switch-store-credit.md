---
name: bug-hunt-areas-api-device-switch-store-credit
description: Bug hunt of the API's Team devices switch and a customer's store credit over the API (2026-12-08): what was read, nothing found to fix, what is left and why
---

## Which area was it?
- The Team devices switch (`includes/api/device_switch.php`, saved from Settings › API by `includes/settings/api.save.php`): the ceiling, which device application is usable, what a save starts, widens, makes or disables, what is stored and merged.
- A customer's store credit over the API (`includes/api/resources/customer_credit.php`): `GET /customers/{id}/credit`, issue and void, the account pick, the card answer and its schema, the reason required.

## What was read and found clean?
- Usable is the same test in all three places: `api_device_switch_app_usable()` (active, `expires_at` not before now), `api_device_app_usable_where()` and `api_device_app_check()`; the switch and sign-in agree on an application expiring this second.
- The plan: off disables every active device application, expired ones included, and keeps the rows; on picks the oldest usable one, else the oldest and clears a past expiry only; the merge never removes an operator's scope; an unchanged save writes nothing.
- The save runs only where `api_apps.kind` exists, the same condition the card is drawn under, so a site without the column never has its applications disabled by a missing box.
- Store credit: the account pick (none 409, several 422, someone else's 422), the customers row rule before the 503, `amount` as whole minor units 1..100000000 (router type `money`), `last_day` through `pg_credit_last_day_expires()` with the dry run naming the same day back, reason trimmed and required, 255 the same as `PG_CREDIT_REASON_LENGTH`.
- Void: only a bound card of the record's accounts (404 otherwise), the balance written over the one read (409 on a spend meanwhile), the same checks and order as the customer screen's Void (`pg_credit_staff_post()`); the audit line names the application (`pg_audit_actor()`).
- The answer never carries the code; a voided card reads `used` in the list, as My Account reads it.
- `tests/api_device_switch_test.php` and `tests/api_customer_credit_test.php` pass; `check_api_schema.php` passes.

## What was fixed?
- Nothing: no fault a user meets was found in these two files.

## What is left?
- A card answered right after a void reads `expired` when its last day had already gone by, while the list reads `used` (the answer's SELECT has no notes, so no void reason). Both are true of the card; not changed.
- A void through the API writes `gift_cards.last_modified_user_id` 0 (`pg_credit_void()` reads `USER_ID`, empty on an API call without a panel session), so the gift card screen names nobody as the last editor; the audit trail names the application. Outside this hunt's two files; not changed.
- A card's `expires_at` is only the store credit end: a staff `expiration_date` set on the gift card screen shows in `last_day` alone. Documented in the route's details; not changed.
