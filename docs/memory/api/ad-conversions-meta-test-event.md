---
name: ad-conversions-meta-test-event
description: Meta Conversions API "Send a test event": the 1.00 test purchase, its fixed user_data, never sent without the test event code (#14133)
module: ad_conversions_meta
---

## What does "Send a test event" send?
- A 1.00 purchase in the site's currency, id `pg-test-<time>`, with the stored test event code (`pg_ad_conversion_meta_send_test()`). The test code goes only on this path, never with a queued row.
- Its `user_data`, on this path only (`pg_ad_conversion_meta_test_user_data()`): `external_id` the SHA-256 of `pinegrap-test`, `client_user_agent` "Pinegrap test". A refusal shows Meta's words.
- Architect (2026-11-21), channel message: those two fixed fields, nothing of a real person (not the panel user's address or browser), and nothing added if Meta refuses (#10993).

## Can it go without a test event code?
- No (#14133). Without the code Meta took the test purchase as a real one and counted it in the pixel's figures, while the page said it shows under Test events.
- The page answers "Type the test event code from Events Manager › Test events first." before the send (for "Send a test event" and for Save with the try); `pg_ad_conversion_meta_test_refusal()` refuses it in the test send too, without a call. TikTok does the same (`ad-conversions-tiktok.md`).
