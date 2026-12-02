---
name: bug-hunt-areas-affiliates-points
description: Bug hunt of affiliates and reward points (2026-12-01): faults fixed, the recurring-commission issue, what read clean
---

## What was the area?
- `affiliate_sign_up_form.php`, `affiliate_sign_up_confirmation.php`, `approve_affiliate.php`, `view_commissions.php`, `edit_commission.php`, `edit_recurring_commission_profile.php`, `view_recurring_commission_profiles.php`, `convert_reward_points.php`.
- Behind them: `pg_order_commission()`, `pg_order_complete_commission()`, `update_recurring_commissions()`, `includes/fn/commission_list.php`, `pg_affiliate_approve()`, `includes/fn/store_credit_points.php`, the affiliate part of `get_my_account.php`.

## What did it fix? (PR titled "Bug hunt — affiliates and reward points")
- An approved affiliate sending the sign-up form again replaced its code and orphaned its links and commissions; it also got a second welcome mail, or staff an approval request (`commerce/affiliate-sign-up-sent-again.md`).
- My Account printed the affiliate's commission status in English on every site: `pg_commission_status_label()`.

## What became an issue?
- Recurring commission profiles are written by the calendar, not by the subscription's payments: a store-run subscription of N payments gives N+1 commissions (the order's own plus N), and a cancelled or ended subscription keeps writing them (`commerce/subscriptions-number-of-payments.md`). Needs a decision: issue #12769.

## What read clean?
- The order commission: charged-today lines only, the order discount and gift cards (store credit included) taken off pro rata, minor units, the product's rate limit; voided on cancel and restored (`order-cancel-commissions.md`).
- The point conversion: integer arithmetic, the guarded UPDATE, points put back when no card is written, POST and token, guests refused.
- Approval: group check, POST with token, a second approval writes nothing; the commission screens' status save, totals by status without referral rows.
- Screens on a sandbox (1,440 and 390 px, light and dark): All Commissions, Edit Commission, All Commission Profiles, Edit Recurring Commission Profile, Approve Affiliate drew cleanly. The site's sign-up page showed "undefined" beside the terms box: the design template's own checkbox script, not this area.

Related: docs/memory/workflow/bug-hunt.md
