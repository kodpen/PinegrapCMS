---
name: subscriptions-renewal-keeps
description: What a subscription's renewal keeps: an announced price decrease on its date whatever the price does in between, the first order's language and tax details; what it does not keep
module: subscription_renewal
---

## Does an announced price decrease still apply when the price changes again before its date?
- Architect (2026-12-24): yes. A decrease the subscribers were told applies on its date, whatever the product's price did in between, because the shop gave its word; a later change needs its own announcement and its own date (#19634).
- Told 80 for the 1st, the price then set to 90: 80 is charged on the 1st, 90 from the payment after it. Before, the later notice cancelled the decrease and the 1st charged the old 100.
- `pg_subscription_price_notices()` reads every notice of a row, `pg_subscription_price_open_notices()` those not charged yet; `pg_subscription_price_decrease_until()` moves a dearer change behind the told decrease.
- An announced increase that is not charged yet is still replaced by a later change (`monthly-box-year-hunt.md`): the customer then keeps the lower amount until the new date. Not one a change of the goods told or kept: `subscriptions-change-shop.md`.
- An amount that changes is rounded to whole units of a currency without cents: half a yen cannot be charged.

## Which language does a renewal order speak?
- Architect (2026-12-24): the first order's, so its receipt, invoice, tickets and shipping mail go out in the language the customer ordered in. A language the site has removed since falls back to the site's own.
- `pg_subscription_renewal_language()`; the order keeps it in `legal_acceptance` (`pg_lang`, null for the site's own, and no document shown), where `pg_order_mail_lang()` reads it. Before, a renewal kept none.
- No legal documents are copied to it: the customer accepted them on the first order (`decisions-made-product-83.md`).

## Which tax details does it take over?
- The ticked tax-exempt box while the exemption holds, and the VAT id with its latest check while VIES confirms it (`subscriptions-renewal-vat-id.md`), and the member state on the line (`order_items.tax_country`). Before, the amount was free of tax but the receipt and the invoice carried no reverse charge note, and the OSS report did not know the sale.

## Whose contact does it carry?
- The first order's; one that was deleted is replaced on both orders (`core/order-contact-gone.md`).

## Which answer to marketing mail does it carry?
- The first order's, and no where the address has refused since (`order-opt-in-nobody-asked.md`).

## What does it not keep?
- The card's type and last digits, the campaign and affiliate codes: they belong to the visit of the first order.
- The subscription's own mails (renewed, failed, price changed) are one text of the store's campaign profile, in the site's language.

Tests: `tests/subscriptions_price_decrease_test.php` (cents, three decimals, whole yen, a customer in another time zone), `tests/subscriptions_renewal_keeps_test.php`.

Related: docs/memory/commerce/subscriptions-price-notice.md, docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/customer-other-language-after-order-hunt.md
