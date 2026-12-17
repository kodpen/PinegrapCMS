---
name: referral-programme-hunt
description: Bug hunt of the referral programme (2026-12-17): the cancel race under the lock, row before credit, a restore whose credit failed, the self check by the buyer's account e-mail; what read clean
module: referral
---

## What was fixed?
- A cancel or refund during a reward's wait for the referrer's lock (up to 10 s) found no row to take back, and the reward then stood on a cancelled order. Now the order is read again under the lock (check answer `order`) and the cancel and refund take-backs run under the same lock (`pg_referral_order_locked()`, `pg_referral_lock_name()`).
- The reward gave the credit, then wrote its `commissions` row unchecked: a failed write left credit that no cancel could take back and no done guard. Now the row is written first and checked; a credit that fails deletes it.
- A restore whose credit failed left the row `paid` with no card and logged the reward as given. Now the row goes back to `ineligible` / `status_before_cancel` `paid`.
- The self check read only the billing e-mail while the friend check read the buyer's account e-mail too: a referrer's second account (a +tag of their own address) billing another address passed as a friend. Now both are matched (`referral-checks.md`).

## What read clean?
- The signed code and its one spelling, the friend check's folding, the busy retry list, the value in base units and the refund sum (`order_refunds` against `refunded_amount`, every refund path calls the take-back), the settings save and its refusals, the mail's escaping, My Account's part (escaping, totals), the Referrals Report's gate and name cells, the Commissions readers (cancel and restore of affiliate rows touch no referral row).

## What was left?
- The friend's offer is put in the session on arrival for anyone following a link, the referrer included (no reward, but the offer). A product question, not changed.
- The household limit stays (`referral-checks.md`).

## Tests?
- `tests/referral_test.php`: `test_referral_check_refuses_an_order_no_longer_complete`, `test_referral_check_self_by_the_buyer_account_email`, `test_referral_take_back_runs_under_the_reward_lock`, `test_referral_reward_row_and_credit_stay_together`.
