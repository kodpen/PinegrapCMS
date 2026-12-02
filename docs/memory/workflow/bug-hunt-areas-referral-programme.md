---
name: bug-hunt-areas-referral-programme
description: Bug hunt of the referral programme (2026-12-02): My Account part, link and arrival, take-back, referral sources and their routes; what was fixed, what read clean
---

## What was the area?
- The referral programme's customer side and its lists: My Account's "Refer a friend" part (`widgets_referral.php`, flags `has_referral`/`can_refer`, `__referral_url`), the referral link and the arrival (`pg_referral_arrival()`, `init_tracking()`), the reward at completion and its take-back on a cancel, refund or restore, the referral sources (screens, quick edit, checkout pick lists, `/store/referral-sources`).
- The rules and money of `referral.php`, the settings card and the Referrals Report were read by `bug-hunt-referral-money.md` (#10627); this hunt read them again only where the above calls them.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/referral-account-part.md, docs/memory/api/api-store-lookups.md
