---
name: subscriptions-renewal-keeps
description: What a subscription's renewal keeps of what the customer was told and ordered: an announced price decrease on its date whatever the price does in between, and the language of the first order
module: subscription_renewal
---

## Does an announced price decrease still apply when the price changes again before its date?
- Architect (2026-12-24): yes. A decrease the subscribers were told applies on its date, whatever the product's price did in between, because the shop gave its word; a later change needs its own announcement and its own date.
- An announced increase that is not charged yet is still replaced by a later change (`monthly-box-year-hunt.md`): the customer then keeps the lower amount until the new date.

## Which language does a renewal order speak?
- Architect (2026-12-24): the first order's, so its receipt, invoice, tickets and shipping mail go out in the language the customer ordered in. A language the site has removed since falls back to the site's own.

Related: docs/memory/commerce/subscriptions-price-notice.md, docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/customer-other-language-after-order-hunt.md
