---
name: bug-hunt-areas-ad-conversions-2
description: The second bug hunt in the ad conversion uploads (GA4, Meta), 2026-12-05: what it fixed, opened and read clean
---

## Which area was it?
- `includes/fn/ad_conversions_ga4.php`, `ad_conversions_meta.php` and their callers: which orders are sent, the payload, consent, retries and the record of what was sent. The first hunt: `bug-hunt-areas-ad-conversions.md`.
