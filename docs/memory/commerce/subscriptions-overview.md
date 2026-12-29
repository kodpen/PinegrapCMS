---
name: subscriptions-overview
description: Start file of the store-run subscriptions memory: which subscriptions-*.md file answers what, from the checkout and the saved card to renewals, My Account, the panel and the mails
module: subscriptions, subscription_renewal, subscription_card_saved
---

## Where do I start?
- `subscriptions.md`: tables, driver operations, statuses, dates, the sealed card. `subscriptions-decisions.md`: why it is built so.

## How is a subscription sold?
- Which completion makes the rows: `subscriptions-completion-paths.md`; a later start: `subscriptions-later-start.md`, begun before the order completed: `subscriptions-start-day-midnight.md`; what Number of Payments counts: `subscriptions-number-of-payments.md`.
- Nothing is charged today: the contract `subscriptions-save-card.md`, the checkout `subscriptions-save-card-checkout.md`, the services `subscriptions-save-card-stripe.md` and `subscriptions-save-card-iyzico.md`; what the order keeps of the card `card-kept-by-order.md`.

## How do the services charge it?
- `subscriptions-stripe.md`, `subscriptions-iyzico.md`, `subscriptions-iyzico-replaced-card.md`; missing keys `subscriptions-provider-keys.md`; a card this site cannot open `subscriptions-unreadable-card.md`; a card of an earlier account `subscriptions-card-of-earlier-account.md`.

## How does it renew?
- `subscriptions-renewal.md`; what a renewal keeps `subscriptions-renewal-keeps.md`; not sent or no answer `subscriptions-renewal-not-sent.md`; held `subscriptions-held-renewal.md`; with Commerce off `shop-off-renewals-wait.md`; resumed `subscriptions-resume-charge-date.md`.
- Amount and tax: `subscriptions-customer-price.md`, `subscriptions-price-notice.md`, `subscriptions-renewal-tax-rate.md`, `subscriptions-renewal-vat-id.md`, `subscriptions-market-currency.md`. Address: `subscriptions-delivery-address.md`. Commission: `subscriptions-affiliate-commission.md`.

## Who sees and changes it?
- Customer: `subscriptions-account.md`, `subscriptions-skip.md`, `subscriptions-mails.md`. Staff: `subscriptions-operator-screen.md`, `subscriptions-operator-words-errors.md`. The name shown: `subscriptions-product-name.md`. The lock of every change: `subscriptions-move-lock.md`.
- Order cancelled: `order-cancel-subscriptions.md`. API: `api/api-customer-subscriptions.md`.

## What did the hunts find?
- `subscriptions-hunt.md`, `subscriber-card-expires-hunt.md`, `subscriptions-save-card-hunt.md`.

## Where does the buyer read the renewal before buying?
- `subscriptions-said-before-buying.md`.

Related: docs/memory/commerce/payment-drivers.md
