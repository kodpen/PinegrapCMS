---
name: design-template-magazine-refresh
description: Magazine template 1.3.0 (TR12): the Listen block in the story, the Notify Me block on the newsletter page, a paid subscription (monthly, yearly) with its page and shop pages; its features
---

## What did 1.3.0 add?
- The palette's Listen block ([[designer-blocks-listen]]) in the story's header, under the byline, inside the `article`, so `pg_listen.js` reads the story; the template's `$listen` draws the block's markup, filled buttons (the template allows no outlined button with words), and ships the `pg-listen` rule in its User Styles.
- The palette's Notify Me block ([[visitor-push-block]]) as the last band of the newsletter page (`#notify`), in the magazine's words ("Hear when a new issue is out", button "Turn on notifications").
- A paid subscription: page `subscribe` (two plan cards with `_fx` slide-up, how it works, the free ways to follow) and the shop's pages `product`, `cart`, `checkout`, `order` and `email_order`, each `requires` ecommerce. Without the shop the page stands and the cards point to the contact page.
- `features`: `forms`, `commerce`, `site_push`, and `ads` since 1.5.0 ([[design-template-features]], [[design-template-member-gift-features]]).

## What is the subscription product?
- Catalog group Subscriptions with one group per plan (`subscription_monthly`, `subscription_yearly`) holding one product each: `PGM-SUB-1` monthly (USD 6, TRY 199) and `PGM-SUB-12` yearly (USD 60, TRY 1990), not shipped, `'recurring' => array('period' => …)`.
- The catalog maker turns `recurring` into the products columns through `_pg_tpl_recurring_columns()` (`includes/fn/designer.php`, pure): `recurring` 1, `payment_period`, `number_of_payments` (`payments`, 0 until cancelled), `start` 0, not shipped; an unknown period adds nothing. Any template can use it (gym, coworking, podcast lines of the plan).
- The stories stay free to read: a subscription buys no access. My Account shows the `subscriptions` section (heading "My Subscriptions" under `has_subscriptions`) to pause, cancel or change the card.

## Where is each linked?
- Masthead's Subscribe button and the drawer: `{{page:subscribe}}` (it pointed to the newsletter before 1.3.0). Footer: Subscribe under The magazine; Notifications (`{{page:newsletter}}#notify`) under Your account. The site search knows `#plans`.

## What does it not do?
- Notify Me shows only with Site Settings, Features, Visitor notifications on and a key; Listen only where the browser has a voice for the page's language.
- A recurring charge needs a payment service with store-run renewals (iyzico, Stripe); the template does not set one up.

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. Opening the template again makes the Subscriptions groups once.

## Which tests cover it?
- `tests/design_template_magazine_refresh_test.php`; counts in `tests/design_template_magazine_test.php`.
