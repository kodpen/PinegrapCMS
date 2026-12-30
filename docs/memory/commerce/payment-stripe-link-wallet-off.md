---
name: payment-stripe-link-wallet-off
description: Stripe's payment box shows "Link", "Bank" and "Klarna" though Link is off and only the card is sent: wallets link never on the Payment Element, on the checkout and in the trial application
module: payments
---

## What was the fault?
- With Offer Link and Klarna off, `prepare()` answers `payment_method_types` `['card']`, yet Stripe's box showed "Link", "Bank" and "Klarna" (seen on a test site, 2026-12-30). `allowedPaymentMethodTypes: ['card']` does not keep Link's wallet out.
- `elements.create('payment', { wallets: { link: 'never' } })` takes all three away (tried on that page).

## What is sent now?
- While `client.payment_method_types` does not hold `link`, the Payment Element is made with `wallets: { link: 'never' }`; while it does, with no options, as before.
- The list is the state of the switch: `pg_payment_stripe_method_types()` puts `link` in it only with Offer Link on, also for an order that repeats and for a card only saved. No field was added to the page's data.
- Apple Pay and Google Pay are not named in the option and stay as Stripe decides.

## What does the switch's help say?
- That Link is shown beside the card while it is on (it has to be on in Stripe too) and not shown while it is off. It does not say "only the card": iDEAL, Klarna and the others have switches of their own and stay in the box with Link off.

## Where is the box drawn?
- `assets/js/payment_hosted.js`, `draw()`: checkout, order preview, a form's payment step, and again when the total reaches or leaves 0.
- `tools/storefront_trial_app.php`, `storefront_trial_script()`: the trial application of the storefront API.
- An application of the storefront API draws its own box and has to do the same; the description of `POST /storefront/checkout/payment-intent` says so.

## How is it verified?
- `tests/payment_stripe_link_wallet_test.php` runs both scripts in Node with a stand-in for Stripe.js, with Link on and off. Stripe's real box needs a connected account: looked at on the test site.

Related: commerce/payment-driver-stripe.md, commerce/payment-stripe-method-list.md, api/api-storefront-card-fields.md
