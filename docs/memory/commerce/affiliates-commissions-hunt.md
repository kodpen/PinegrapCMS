---
name: affiliates-commissions-hunt
description: Bug hunt of affiliates and commissions (2026-12-11): what was fixed, what read clean, what was left
---

## What was fixed?
- The affiliate sign-up form ran while the affiliate program was off; it now refuses (`affiliate-sign-up-code.md`).
- The sign-up form stored a code past 50 characters (cut in the group offer's key code) or shaped like a referral code (its commissions read as referral rows); both are refused (`affiliate-sign-up-code.md`).

## What read clean?
- `approve_affiliate.php` and `pg_affiliate_approve()`: group check, the confirm-then-POST approval, the guarded single approval and welcome.
- Commissions and Recurring Commission Profiles lists, their status totals (one contact per code, affiliates only), Edit Commission's status write (`pg_commission_status_save()`, shared with the API), Edit Recurring Commission Profile.
- Order cancel and restore of commissions and profiles; cancelled-order badges; the full-refund paths (they act on already cancelled orders).
- `pg_order_commission()` rounding: the float product matched `pg_percent_of()` on every case tried.
- `GET /commissions`, `POST /commissions/{id}`, the recurring profile routes, `POST /affiliates/{id}/approve`.
- `?a=` sent as an array is dropped by `get_page.php` before `init_tracking()`.

## What was left?
- #15072: an affiliate earns a commission on their own order (no "self" check as the referral programme has); a product decision for the architect.
- The contact screen still accepts a long or referral-shaped code (`pg_contact_form_affiliate_code_refusal()`); staff-typed, outside the sign-up form.
- A `software[affiliate_code]` cookie sent as an array reaches `get_affiliate_code()` as an array; only the sender's own visit is touched.
