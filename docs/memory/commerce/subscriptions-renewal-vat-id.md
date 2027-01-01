---
name: subscriptions-renewal-vat-id
description: A subscription sold under the reverse charge: the daily job asks VIES again about its VAT id before each charge; an id no longer confirmed is told 14 days ahead, then the renewals carry tax (#19878)
module: subscription_vat
---

## When is a subscription's VAT id asked again?
- `pg_subscription_vat_run()`, first in `pg_subscription_renewals_run()` (before the charges, so an answer of the charge day counts): active and past_due rows whose first order is a reverse charge, from 17 days before `next_charge_at` (`pg_subscription_vat_window_days()`: the notice's 14 and three for runs that were missed or VIES being down).
- One answer per charge is enough. An id not confirmed is asked again every day of the window, with the order's own tax number, then the one of the customer's contact when the order may carry it (`subscriptions-renewal-other-person.md`), each when it is another id of the same state (`order-own-tax-number-papers.md`).
- Before, a renewal took `tax_exempt`, `vat_id` and `vat_checked_at` from the first order for ever.

## Where is the answer kept?
- `subscription_events` kind `vat_check`, detail `valid|ended <id> <time> <consultation number>` (`pg_subscription_vat_detail()`), written only when it says something new. No column. The first order is never changed.

## What does each answer do?
- Valid: the renewal order carries the id, the new check time and the consultation number, so its invoice names that day. Under another id than the first order's, its tax number is that id too.
- Not confirmed: `pg_subscription_price_today()` takes the address's rate, the amount moves and the usual notice tells it (`subscriptions-price-notice.md`): taxed from the first renewal on or after the notice's date, never earlier. Found five days before a charge, that charge still goes without tax.
- VIES down: nothing is written; the renewal stays as it was, and the next run asks again.
- A valid id given before the date (My Account's profile, or staff on the contact or the order; on the order alone when it names another person, `subscriptions-renewal-other-person.md`) takes the change back, also on the charge day; one given later ends the tax by a notice of its own.

## Who says why a renewal is without tax?
- `pg_subscription_tax_free_reason()`: `reverse_charge`, `exempt` (the ticked box: `subscriptions-renewal-certificate.md`) or ''. `pg_subscription_renewal_tax_order()` gives the renewal order's tax columns for the amount charged.

## Which limits hold?
- One id is asked once a run for all its subscriptions; 300 questions and a third of the job's time, 90 seconds at most. Charges nearest first, ids already refused last. A member state that fails twice is left out for the run, VIES failing three times in a row ends the questions.
- So one run writes at most the notices of 300 ids; a site with more spreads them over days, and what was not asked renews as before.

## Where is the reason read?
- The `price_notice` detail is `Y-m-d vat_ended` or `Y-m-d vat_confirmed`, in another currency than the base followed by it and the net price (`pg_subscription_notice_parts()`); every reader gets the date alone and `reason`.
- Mail: `^^subscription_change_reason^^`; a profile that does not use it gets the sentence at the end of its text (`create_auto_email_campaigns()`, `unless_named`).
- The Subscriptions screen: a "Tax" row and the history; My Account under the new amount; API and webhooks `new_amount_reason`.

## What does it not reach?
- The older gateways' own profiles are charged by the gateway and have no row here.
- The billing address stays the first order's (`decisions-made-product-316.md`): a buyer who moved is taxed by it once the old id ends.

Tests: `tests/subscriptions_renewal_vat_id_test.php`.

Related: docs/memory/commerce/eu-vat-check.md, docs/memory/commerce/subscriptions-renewal-tax-rate.md
