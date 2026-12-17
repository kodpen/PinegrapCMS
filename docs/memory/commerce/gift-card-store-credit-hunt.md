---
name: gift-card-store-credit-hunt
description: Bug hunt of store credit (2026-12-17): a later expiration date given on Edit Gift Card or the API now moves expires_at; what read clean
module: store_credit
---

## What was fixed?
- Staff who gave a store credit card a later Expiration date on Edit Gift Card (or `expires_on` on `POST /gift-cards/{id}`) saw it saved, but the card still stopped at its old `expires_at`: the checkout refused it and the general job wrote its balance to 0 with "Store credit expired on …".
- Now the save moves `expires_at` with the date: `pg_credit_extended_expires_at()` (pure) and its SET item `pg_credit_expires_at_sql()`, in `pg_gift_card_form_write()` and `api_gift_card_update_sql()` (5th argument `pg_credit_ready()`). A later last day: start of the day after it (site time zone, held at 4294967295); a cleared date: 0 (never); the same or an earlier day: unchanged, as the readers already stop a card at the earlier of both. Only cards with `user_id` > 0 are touched.
- The same day saved again moves nothing, also for a card that ends at a time in the day (now + days).
- Edit Gift Card's audit line records the moved `expires_at` beside a changed balance. The expiring notice follows the new end (it reads `expires_at`).
- Test: `tests/store_credit_last_day_edit_test.php`.

## What read clean?
- Issue, void, reduce and expiry writers (all over the balance read), the points conversion (guarded UPDATE, floor value), the take-back plan.
- Checkout: sync lock, plan, repeats, the submit's use locks, owner check of a bound card, redemption over the balance read, the currency rate both ways.
- Refunds as credit: cancelled order under the payment refund lock with the status guard, bonus only on payment money, `order_refunds` split.
- API `customers/{id}/credit` (amount validated by the schema, owner of the voided card checked), gift card delete refusal, `edit_user.php` card (rights, owner of the voided card).

## What was left?
- `submit_order.php` checks a card's `expiration_date`, not `expires_at`; with the fix above both agree except for a submit in the minute a card ends, which the redemption still takes.
