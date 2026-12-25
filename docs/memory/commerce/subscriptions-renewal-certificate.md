---
name: subscriptions-renewal-certificate
description: A subscription sold tax-exempt follows the customer's tax exemption certificate at each renewal: its end is told 14 days ahead, then the renewals carry tax; a certificate renewed in time takes it back
module: subscription_exemption
---

## How long does a tax-exempt subscription renew without tax?
- While a certificate on the customer's contact holds where the renewal is taxed, on the renewal's own day (`pg_subscription_exemption_holds()`, which asks `pg_contact_tax_exempt()`). The last day itself is free. Before, it stayed exempt for ever.
- Setting "Only for customers with a certificate" off and no certificate on the contact: for ever, as the box was ticked.
- Any certificate on the contact decides, also one that ended before the order was placed or holds in another state; the checkout asks the same `pg_tax_exemption_rows_decide()`.
- "Allow tax-exempt" switched off ends no running exemption; it is for new sales.
- The contact is the account's, else the first order's (`pg_subscription_contact_id()`).
- A line that was taxed in a partly exempt order stays taxed, whatever certificate comes later. A VAT id goes its own way (`subscriptions-renewal-vat-id.md`).

## When is the end told, and when is it charged?
- By the usual price notice, reason `exemption_ended`, from the first renewal at least 14 days away. The notice asks for that renewal's day, but looks at most 17 days ahead (14 and three for missed runs), so a yearly customer is not told months early of a certificate that will be renewed.
- Found later than that: the renewal in between is still charged without tax and its order stays marked exempt. The amount charged decides (`pg_subscription_renewal_tax_order()`).
- Turning the setting on tells every exempt subscriber without a certificate at the next daily run.

## What happens to a notice when the certificate is renewed?
- It holds on the date told: the old amount is told again (`exemption_valid`) and the told increase is never charged. `pg_subscription_exemptions_run()` does this before the charges, so a certificate added on the charge day counts.
- It holds on that date but ends before the next renewal: one notice with the same amount and the later date (`later` in `pg_subscription_exemption_state()`), the only case the same amount is told twice.
- It is still over on that date: nothing, what was told is right.
- Tax charged already: the lower amount is told only for a renewal day the certificate holds on.

## Where is it said?
- Mail and My Account: the reason's sentence; the Subscriptions screen: the "Tax" row and the history; API and webhooks `new_amount_reason` `tax_exemption_ended` / `tax_exemption_valid`.

## What does it not reach?
- The older gateways' recurring profiles are charged by the gateway at the amount they were made with and have no `subscriptions` row: they stay exempt and nobody is told.

Tests: `tests/subscription_exemption_test.php`.

Related: docs/memory/commerce/tax-exemption-checkout.md, docs/memory/commerce/subscriptions-price-notice.md, docs/memory/commerce/subscriptions-renewal-tax-rate.md
