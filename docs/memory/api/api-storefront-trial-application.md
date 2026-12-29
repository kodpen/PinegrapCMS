---
name: api-storefront-trial-application
description: tools/storefront_trial_app.php: a small shop front on another host, to pay a storefront API order with Stripe's own card fields in test mode; how a round of four walks is done
---

## What is it?
- One PHP file for PHP's own server, on any computer with PHP 7.1 or later. It makes a cart, fills the checkout, builds Stripe's card fields from the answer of `payment-intent`, and confirms from its server side. What a round is for: [[api-storefront-payment-services]].
