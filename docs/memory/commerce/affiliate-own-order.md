---
name: affiliate-own-order
description: An affiliate earns no commission on their own order: account, contact or folded e-mail, shared with the referral self check
module: order_completion
---

## Does an affiliate earn a commission on their own order?
- No (#15235, fixes #15072). `pg_order_affiliate_rate($code, $buyer)` returns null when the buyer is the affiliate, so no commission line and no recurring commission profile is written.
- `orders.affiliate_code` is still written, so the order still shows which code it came with.

## What counts as "own"?
- The same account (the affiliate contact's lowest `user_id`), the same contact, or the billing e-mail folded by `pg_referral_fold_email()` equal to the account or contact e-mail.
- One comparison: `pg_referral_is_self()` in `includes/fn/referral.php`, also the "self" arm of `pg_referral_check()` (`referral-checks.md`). Never a second copy.
- The rate decision is the pure `pg_order_affiliate_rate_of($row, $buyer)`; `pg_order_affiliate_row()` reads the affiliate.

## Which paths check it?
- `submit_order.php` and `pg_order_complete_from_payment()` pass the buyer (user_id, contact_id, billing e-mail).
- A renewal the store runs itself pays only through the recurring profile. `pg_subscription_renewal_commission_write()` skips a profile made before #15235 when the renewal order is the affiliate's own (`pg_subscription_renewal_is_own_order()`).

## Tests?
- `tests/affiliate_own_order_test.php`.
