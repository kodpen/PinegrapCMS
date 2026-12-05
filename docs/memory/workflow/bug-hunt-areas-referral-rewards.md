---
name: bug-hunt-areas-referral-rewards
description: Bug hunt of the referral rewards (2026-12-05): the signed code, pg_referral_check(), the reward at completion and its take-back and restore; what was fixed, what read clean
---

## What was the area?
- `includes/fn/referral.php` and its callers: the signed referral code on the affiliate rails, `pg_referral_check()`, the commissions row and store-credit reward at completion, the take-back on cancel or refund and the reward again on restore.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/referral-rules.md
