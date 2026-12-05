---
name: bug-hunt-areas-carrier-webhook
description: Bug hunt of the shared carrier webhook (2026-12-05): no fault found, what was read clean, what was left and why
module: carrier_webhook
---

## Which area was hunted?
- `includes/fn/carrier_webhook.php` whole: the receiver (`pg_carrier_webhook_receive()`), key and retired-key checks, headers, signature hook, label lookup, the message decision, unknown-shipment note, rate limit, registration and removal (`pg_carrier_webhook_sync()`), the by-hand mode and the Shipping card's webhook line (`commerce/carrier-webhook.md`, `carrier-webhook-drivers.md`). Drivers' own readers were not changed (other hunts hold them).

## What was fixed?
- Nothing: no fault was found. Tests of the area (`tests/carrier_webhook*_test.php`) pass.

## What was read clean?
- Answer order: 405, 404, 429, 503, 403 (off, no key, or a retired key: no firewall offence), 401 wrong key (offence), 413 by length and by reading one byte past 1 MiB, 401 wrong signature, 400, 200 with counts.
- Headers by lower-case dashed name, so `Sendcloud-Signature` and `X-Webhook-Signature` reach the drivers' verify.
- The label row carries what `pg_shipment_tracking_decide()` and `_apply()` read (status, status_at, carrier, tracking_url, number, ship_to_id, order_id); `apply()` reads the order type itself when the row has none.
- Decision: return label or return flag, inactive label, row gone, incomplete or cancelled order, an arrived or returned parcel, a failed answer, an older status (an arrival is never too old), nothing new; each message re-reads its row, so two events in one body do not overwrite each other.
- Keys: the dropped key joins the last five retired keys; new keys retire the old key, a failed registration keeps it for the address added by hand; Kargonomi's `webhook_secret` is set and dropped by its own register and remove.
- Disconnect (`connections.php` `label_remove`) removes the webhook while the keys still reach the service, and `pg_label_forget_keys()` keeps the retired keys.
- The unknown note and the delivered log reach the activity log, which `convert_text_to_html()` escapes on the Logs screen.

## What was left, and why?
- A parcel row stamped by a message without a time (Basit Kargo's status change, dated at arrival) can make a later movement message with an earlier trace time read as stale; the status-change message for the same event still applies, so no news is lost.
- After a failed registration the address added by hand and a later successful registration both post: each message comes twice and the second is "same". By design ("save again to retry").
- A webhook arrival stamps every parcel of the address through `pg_shipment_delivered()`, as the hourly poll does: the tracking write-back's behaviour, not this file's.
