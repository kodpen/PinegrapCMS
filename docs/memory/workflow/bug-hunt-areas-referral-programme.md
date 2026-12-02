---
name: bug-hunt-areas-referral-programme
description: Bug hunt of the referral programme (2026-12-02): My Account part, link and arrival, take-back, referral sources and their routes; what was fixed, what read clean
---

## What was the area?
- The referral programme's customer side and its lists: My Account's "Refer a friend" part (`widgets_referral.php`, flags `has_referral`/`can_refer`, `__referral_url`), the referral link and the arrival (`pg_referral_arrival()`, `init_tracking()`), the reward at completion and its take-back on a cancel, refund or restore, the referral sources (screens, quick edit, checkout pick lists, `/store/referral-sources`).
- The rules and money of `referral.php`, the settings card and the Referrals Report were read by `bug-hunt-referral-money.md` (#10627); this hunt read them again only where the above calls them.

## What did it fix? (#12957)
- The system checkout's "How did you hear about us?" (`get_billing_information.php`, `get_express_order.php`) read `referral_sources` with no ORDER BY: the Sort Order set on the screen did nothing there. Every pick list now orders by `sort_order, name` (the staff list by `select_referral_source()` had no name tie-break). Test `test_referral_source_pick_lists_follow_sort_order`.
- My Account's "Rewards earned" and "Store credit earned" summed only the 50 rows the part lists. `pg_referral_account_totals()` reads every referral row of the code (`test_referral_account_view_totals_over_every_row`).
- At 390 px the totals line wrapped after its "·", left hanging at a line end. The two totals are whole items in a wrapping flex row, no separator; the designer canvas twin too (`test_referral_account_totals_wrap_whole`).

## What read clean?
- The arrival: `init_tracking()` keeps `?a=` for the visit and the marketing cookie, `pg_referral_arrival()` keeps it for the visit with tracking off and adds the friend's offer only when no code is there (`?o=` wins); `submit_order.php` takes the visitor's code over the cart's.
- Take-back: a cancel's commission void touches only pending/payable rows, so the referral row stays `paid` for `pg_referral_order_cancelled()`; refunds from the order screen and returns call `pg_referral_order_refunded()` after their refund row; restore gives a new card only when the value still counts.
- The account part: hidden, affiliate, no-order and ready states, the link through `pg_affiliate_link()` with `HOSTNAME_SETTING`, share links escaped; the referral source screens, quick edit and `/store/referral-sources` (types and lengths by the schema, 422/409 by the screen's check).
- Screens on a sandbox at 1440 and 390, light and dark: the referral part (rendered with the site's Bootstrap 5.3.8, as no starter page carries the section), Settings › Ecommerce › Referral programme, Referrals Report, All Referral Sources, create and edit: no overflow, no script error but the fix above.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/referral-account-part.md, docs/memory/api/api-store-lookups.md
