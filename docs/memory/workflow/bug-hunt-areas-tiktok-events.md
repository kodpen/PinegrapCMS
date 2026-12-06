---
name: bug-hunt-areas-tiktok-events
description: The bug hunt in the TikTok Events API sender (2026-12-06): what was read, the two faults fixed, what was left and why
module: ad_conversions_tiktok
---

## Which area was it?
- `includes/fn/ad_conversions_tiktok.php` and its tests: the rows of `tiktok_events`, the body, TikTok's answers, the settings and sealed token on `connections.php?service=tiktok_events`, the "Connection details" card. Read after `bug-hunt-areas-ad-conversions.md`, whose fixes were not repeated.

## What was fixed?
- Begin checkout and add to cart went to TikTok without the phone. The order's phone was looked up with the event id taken as the order's reference, true only for a purchase; `checkout-<ref>` and `cart-<ref>-<n>` found no order. Now `pg_ad_conversion_tiktok_order_reference()` reads the reference out of each event id (none for a Lead or a registration).
- "Send a test event" with an empty "Test event code" posted the 1.00 test purchase without `test_event_code`, so TikTok counted it as a real purchase while the page said it shows under Test events. Now the page answers "Type the test event code from Events Manager › Test events first." and `pg_ad_conversion_tiktok_test_refusal()` refuses it without a call.

## What was read and found clean?
- Event names, the refund refusal, `event_time` in seconds, `event_id` as the dedup key, `page.url`, `properties` empty for Lead and registration, value and prices from minor units through `pg_ad_conversion_decimal()`, currency upper-cased, `order_id` only with an order number.
- The person: e-mail hash, E.164 phone hash with +, `ttp`, `ttclid`, `ip`, `user_agent` only when the row carries the person; a counter sale sends an empty `user`.
- Answers: 2xx with code 0 sent; 40100 and 50000 up tried again as 429; other codes given up; HTTP errors keep their status; `request_id` cut to 60 characters, the message to 500.
- The token only in the `Access-Token` header, sealed on save, never drawn back; an empty token field keeps the stored one.

## What is left?
- Meta's "Send a test event" has the same empty-code fault in `ad_conversions_meta.php`, outside this hunt's file: `bug` issue #14133.
- A stored token that no longer opens (the site key changed) is reported as "The pixel code or the access token is missing.", not as a token to paste again. Wording only, not changed.
