---
name: api-devices-hunt
description: Bug hunt of the external API's device side (pairing, refresh rotation, device sessions and lists, notifications, native push): what was fixed, what read clean, what was left
---

## What did the hunt fix?
- The push sender (`pg_push_notify_user()`, `includes/push.php`) wakes a row registered from a device or OAuth connection (`auth_selector` `api:<id>`) only while that device can still call the site: its `api_devices` row is there, its refresh token has not run out, and its application is active and not past `expires_at` (`pg_push_api_device_id()`, `pg_push_api_device_wakeable()`, pure).
- Before, a phone whose Team devices switch was turned off, or whose application expired, kept getting badge pushes it could not open; an ended refresh waited for the API tidy-up. With the switch off the rows stay, so turning it on wakes the phones again (`api-team-devices-switch.md`).
- `POST /push/subscribe` deletes `old_endpoint` only when it is the caller's own browser row (`user_id`, `provider = ''`), as `POST /push/unsubscribe` already ruled; a native row ends through `POST /push/devices/delete`, which tells the broker.
- Tests: `tests/api_devices_push_test.php`.

## What read clean?
- Pairing (`includes/api/pairing.php`, `device_pairing.php`): code shape, HMAC lookup, 300 s, one use by conditional UPDATE with `mysqli_affected_rows`, bound to the person and the application, CSRF token on the screen, refusal while impersonating, pending codes forgotten with the person's sessions.
- Refresh (`api_auth_refresh()`, `api_device_rotate_pair()`): application checked before the exchange, owner rights after it with revoke, replay after grace revokes, the conditional UPDATE.
- `api_device_authenticate()`: application kind and switch, disabled account, owner rights and scopes recomputed on every call.
- `GET /auth/devices` and its delete: the caller's own rows only. `POST /auth/logout`: same answer whether or not the token exists.
- A failed query: the API's `api_query()` and the panel's `db()` both stop with an error, so no write here is taken for success.

## What was left?
- A demoted account (no right a device can use) keeps its device row until its next refresh revokes it; its pushes carry only the badge, which `pg_push_badge()` counts by the person's own rights.
- The sessions screen's test push (`view_sessions.php`) sends to a row whatever its device's state: the web sign-in sessions area.
