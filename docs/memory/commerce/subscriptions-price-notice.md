---
name: subscriptions-price-notice
description: Subscription price change (decided in #3311, PR #3495): price_notice event 14 days ahead, subscription_price_changed mail, applied from the first renewal on or after its date, step 11.0.132
module: subscription_renewal
---

## When is a price change told?
- `pg_subscription_price_notices_run()` runs at the end of `pg_subscription_renewals_run()` (daily job): every active or past_due row with a next charge, read in batches of 200 with the first order's line, `products.price` and the latest `price_notice` amount (`pg_subscription_price_notice_sql()`).
- New amount: `pg_subscription_price_amount()` = the customer's price (`subscriptions-customer-price.md`) × line quantity + the tax at today's rate (`subscriptions-renewal-tax-rate.md`).
- Compared with the amount last told (the latest notice, else `subscriptions.amount`): an increase and a decrease alike; the same amount is never told twice (one exception: `subscriptions-renewal-certificate.md`). A price set back before its date is told again (the old amount), which cancels a pending increase; a told decrease stays and is charged first (`subscriptions-renewal-keeps.md`).
- Effective date (`pg_subscription_price_effective_at()`): `next_charge_at` when at least 14 days away (`pg_subscription_price_notice_days()`), else the next date of the series after it (one period later).
- Not told when the last payment comes before that date: `monthly-box-year-hunt.md`.
- Written under the renewal's lock and checked again inside it: event kind `price_notice`, `amount` = the new charge amount (minor units, tax included), `detail` = the date `Y-m-d`, and a VAT id's (`subscriptions-renewal-vat-id.md`) or exemption's reason. No column.
- A donation is never compared: its amount is the giver's (`supporter-gives-hunt.md`).
- Only one kept in the base currency is compared with the product's price; in another, only its tax moves (`subscriptions-own-currency-tax.md`).
- A line sold below it by an offer is told the price without the offer on the first run, as decided.

## How is it applied?
- `pg_subscription_renewal_run_row()` reads the notices (`$io['price_notice']`); `pg_subscription_price_due()` gives the amount of the last one whose date has come (`date(now) >= detail`) while the row charges another. That amount is charged and written to `subscriptions.amount` with any outcome of the charge (a retry or Stripe's later paid report then sees the same amount).
- The renewal order's line moves with it (`pg_subscription_renewal_figures()`): the product's price and today's tax rate (`subscriptions-renewal-tax-rate.md`).

## Which mail?
- `pg_subscription_mail_action('price_notice')` → `subscription_price_changed`, sent by `pg_subscription_mail_send()` like the other subscription mails (no profile → no mail, and the panel says so: `subscriptions-customer-price.md`).
- Fields: six of `pg_subscription_mail_fields()` (`^^subscription_amount^^` is what is charged until the new date: `pg_subscription_price_before()`) plus `^^subscription_new_amount^^` and `^^subscription_new_date^^` (type date) and `^^subscription_change_reason^^` from `pg_subscription_price_mail_fields()`.
- Step 11.0.132 `upgrade_2026_11_0_subscription_price_notice()` appends the action to `email_campaign_profiles.action` and `email_campaigns.action` (skipped when present).
- The profile form offers it as a commerce action (#3520): `action_item_id` 0.

## Where is it shown?
- `pg_subscription_price_pending()`: the next change to be charged, not the last one told; none when the last of a fixed number of payments comes before its date. API and webhooks: `new_amount`, `new_amount_date`, `new_amount_reason`. My Account: "New amount from <date>: <amount>"; operator row page: fact "New amount", the list: under the amount; both event lists label `price_notice` "Price change notice".

## Tested?
- `tests/subscriptions_renewal_test.php`, `tests/subscription_mails_test.php`, `tests/monthly_box_year_test.php`.

Related: commerce/subscriptions-renewal.md, commerce/subscriptions-mails.md, commerce/subscriptions-decisions.md
