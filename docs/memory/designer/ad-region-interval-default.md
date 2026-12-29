---
name: ad-region-interval-default
description: A blank autoplay Interval (stored 0) turns every five seconds on the classic <ad> region and the Ad Region widget alike, through pg_ad_region_interval_seconds() (#13199)
module: ads
---

## What does a blank Interval do?
- The ad region form takes Interval blank or 1–999 seconds and stores blank as 0 (`pg_ad_region_behavior_errors()`). The form shows a stored 0 blank (`pg_ad_region_form_stored()`): drawn as "0", every later save of the region was refused (#23507). With autoplay on, 0 means five seconds, Bootstrap's carousel default.

## Where is the five seconds decided?
- `pg_ad_region_interval_seconds($stored)` in `includes/fn/ads.php`: below 1 gives 5, else the stored seconds. `pg_aw_rotation()` (the widget) and the classic `<ad>` block of `get_page_content.php` both call it, so `software_initialize_dynamic_ad_region()` never gets 0.
- `software_initialize_dynamic_ad_region()` in `frontend.src.js` and the hand-patched `frontend.min.js` also turns a value below 1 into 5 at its top; the slide timer and the fade branch's return timer both read that one variable.

## What did it fix?
- #13199: a classic dynamic region with autoplay on and Interval blank started a 0 ms timer and flickered (about every half second, held only by the transition). Pinned by `tests/ad_region_widget_test.php` (`test_ad_region_interval_seconds`, `test_ad_region_classic_interval_uses_default`). Seen on a sandbox: slide and fade both turn at five seconds.
