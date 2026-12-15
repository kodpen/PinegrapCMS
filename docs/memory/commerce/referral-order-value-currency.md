---
name: referral-order-value-currency
description: A referred order's value (pg_referral_order_value()) is turned into base minor units before it is compared with referral_smallest
module: referral
---

## Which unit is a referred order's value in?
- Base minor units, as `referral_smallest` is. `pg_referral_order_value()` works out total + gift card discount − surcharge − refunds in the order's own currency, then turns the sum into base units with `pg_order_base_amount()`.
- An order with another `charged_currency` (a marketplace order) counts at its `charged_rate`; while that rate is not known it counts 0, never its foreign figure as base. A web order is in the base currency and counts as it is.

## Where are the currency columns read?
- `pg_referral_order_currency_sql()` adds `charged_currency, charged_rate` to the order SELECTs of the reward (`pg_referral_order_completed()`), the refund take-back (`pg_referral_order_refunded()`), the restore (`pg_referral_order_restored()`) and the referral report's rows (`pg_referral_report_rows()`); '' while the columns are not there, so every order then counts as base.

## What was the symptom?
- On a TRY store a EUR order of 90 EUR was compared in euro cents with a smallest order set in lira, so it failed the smallest-order check (and a refund took the reward back) though it was worth far more, and the report summed euro cents as lira.

## Tests?
- `tests/referral_test.php`, `test_referral_order_value_in_base_currency`.
