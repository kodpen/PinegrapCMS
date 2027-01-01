---
name: subscriptions-renewal-other-person
description: A reverse-charge subscription whose order names another person: the daily VAT check asks the order's own number alone; what the notice and the panel's "Tax" row say once it ends
module: subscription_vat, subscription_vat_other
---

## Whose number does the daily job ask when the order names another person?
- The order's own alone. An order that names another person than the card, with no company written on it, goes by no number of the card (`order-other-person-no-card-number.md`), so the card's is not asked.
- With a company on the order, or in the customer's own name, the card's is asked after the order's own (`subscriptions-renewal-vat-id.md`).
- Before, a valid number on John's card kept the subscription sold to Jane without tax, and Jane's renewals were written under John's id.
- `pg_subscription_vat_card_number()` puts each card to `pg_order_tax_names_other()`, no second comparison: the account's contact first, then the order's.

## What happens when the order's number is no longer confirmed?
- The usual road: the notice 14 days ahead, then renewals with tax.
- The notice's reason (e-mail, flow mail, My Account, the mail about a changed subscription) says that VAT is charged, why, and that the customer can write to the shop. It names no profile and promises no way on without VAT (architect, 2027-01-01): a number in the profile changes nothing here. Every other subscription keeps its sentence.
- Before, it told the customer to enter a valid VAT id in the account's profile.
- `pg_subscription_notice_reason_of()` picks the sentence; every place that tells a customer the reason calls it, not `pg_subscription_notice_reason_text()`. `pg_subscription_vat_idle_numbers()` says whether the profile's number (`profile`) and any card's (`cards`) is left out.
- `new_amount_reason` of the API and the webhooks is the same code as ever.

## How does such a subscription go without tax again?
- The "Tax" row of the subscription's page in the panel says these ways once VIES no longer confirms the number (`pg_subscription_vat_ways_of()`), the first order's only while it has no issued document.
- The old number confirmed again takes the tax back by itself.
- Staff write a valid number on the first order ("Correct the tax number" on View Order). A valid number written on the card, by staff or in My Account, does not take the tax back.
- The first order's number is closed once a document was issued from it (`order-tax-number-correction.md`): then only its own id confirmed again ends the tax, or the subscription is ended and a new one sold.

## What is still asked whatever the names say?
- The id the subscription already runs on: one that moved to the card's id while the order named the customer keeps it.

Tests: `tests/subscriptions_renewal_vat_id_test.php`, `tests/contact_since_card_test.php`, `tests/workspace_flow_mail_fields_test.php`.

Related: docs/memory/commerce/subscriptions-renewal-vat-id.md, docs/memory/commerce/order-other-person-no-card-number.md
