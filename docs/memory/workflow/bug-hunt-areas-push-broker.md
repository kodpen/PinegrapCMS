---
name: bug-hunt-areas-push-broker
description: Bug hunt of native push through the Kodpen push broker (2026-12-06): what was read, the three faults fixed (a refused forget, the cut answer, the broker address's spelling), what read clean
module: push_broker
---

## What was the area, and what was read?
- 2026-12-06: `includes/fn/push_broker.php` whole; its callers `api_push_device_load/_refuse/_register/_unregister()` (`includes/api/resources/account.php`), `api_device_forget_push()` (`includes/api/devices.php`), Stop on the sessions screen (`view_sessions.php`), `pg_push_vapid_token()` and `pg_push_subscription_save()` (`includes/push.php`), the outbound client's options (`includes/api/outbound/http.php`) and every `DELETE FROM push_subscriptions`.

## What was fixed?
- A forget the broker refused (403, 422) counted as an unanswered broker: in a password change or a blocked account the person's other devices were never forgotten and kept the site's broker quota until they expired. Only no answer, 408, 5xx and 429 stop asking now; a refusal is reason `refused` and the next endpoint is asked.
- The broker's answer was cut at the outbound client's default 1000 bytes: a problem+json refusal with escaped Turkish text (about 170 letters) or a register answer with more fields could not be decoded, so the device saw "unreadable" or lost the broker's words. `pg_push_broker_request_options()` (pure) keeps 16 KB.
- A broker address written `HTTPS://Push.Example.com` or with `:443` signed the VAPID token for that spelling as its audience, which the broker's origin does not match: every register was refused as "refused this site". `pg_push_broker_base()` now writes scheme and host in lower case, without port 443.
- Test: `tests/push_broker_test.php`. No live broker exists yet (`PG_PUSH_BROKER_URL` empty); the calls were tried with stubs only.

## What read clean?
- The route gates: a team devices session only, the bundle id checked and every check before `api_dry_run_stop()`, the broker asked only after it; the token never written to a row or a log.
- Register answers: only an https endpoint of at most 500 characters is kept, as `pg_push_subscription_save()` keeps; 429 with Retry-After seconds or date, 1-3600 s; 408 and 5xx are 503 without the broker's words.
- Every delete of a native row asks the broker first (revoke, `POST /push/devices/delete`, Stop); the browser sign-out deletes touch only browser selectors; a disabled account and a privacy erasure delete without asking, as decided.
- On PHP 7 a trailing `?` or `#` on the address passed the check; the address is now rebuilt from its parts, so it calls the same URL it would without them.

Related: docs/memory/api/api-native-push.md, docs/memory/workflow/bug-hunt.md
