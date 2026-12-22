---
name: design-template-gym-renewal-reviews
description: Gym template 1.2.0 (TR19): Unlimited renewed monthly (a recurring catalog product), member reviews with stars, Buy a Membership in the footer, subscriptions, features
module: designer
---

## What did 1.2.0 add?
- Catalog (`members.php`): after the three plans, `GYM-UNLIMITED-MONTHLY` "Unlimited, Renewed Monthly": Unlimited's prices, `'recurring' => array('period' => 'Monthly')`, `membership_days` 31 (a long month leaves no gap day between two charges), not shipped. It sits in the Memberships group, so Buy a Membership lists it with the plans.
- The catalog's `details` are one text for every product (the plans, the renewed plan, the gift cards), so each line names what it is about.
- Buy a Membership's How It Works: a "Rather not buy every month?" box (`#gy-monthly-renewal`, a search section).
- Product page: `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`, no `email_page`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page, `requires` ecommerce) in a `py-5 border-top` section `#gy-reviews` under `product_detail`, fading in (`$fx`), as Marketplace 1.1.0 ([[design-template-market-reviews-favourites]]).
- My Account: "My Subscriptions" and the `subscriptions` section (pause, resume, cancel forms of [[account-subscription-credit-open-blocks]]) above My Orders, both under `has_subscriptions`.
- Footer's For Members: Buy a Membership (`{{page:memberships}}`) only with the shop ([[design-template-shop-answer]]); the header and the other shared parts still link no shop page.
- `features`: `commerce`, `forms` ([[design-template-features]]). Version 1.1.3 → 1.2.0, a fifth highlight.

## How does a template product become recurring?
- `'recurring' => array('period' => 'Monthly')` in a catalog product, read by `_pg_tpl_recurring_columns()` (`includes/fn/designer.php`, landed with the magazine's subscription, [[design-template-magazine-refresh]]): `recurring` 1, the period, `number_of_payments` 0 (until cancelled), `start` 0 (first charge on the order day), not shipped. The customer cannot edit the schedule (the column's default).
- Renewals are store-run subscriptions ([[commerce/subscriptions]]): each paid renewal is an order, so `membership_days` extends the membership again; an unpaid one lapses through the membership job.

## What could not be checked?
- No sandbox run: a renewal needs a payment driver that runs subscriptions; without one the product sells like a plan bought once at checkout.

## Which tests cover it?
- `…_gym_members_test.php` (the monthly product, footer link, comment ids); `…_gym_assembly_test.php` (version, features, highlights, `product_reviews` thread); `…_gym_test.php` (the footer's link only with the shop).

Related: docs/memory/designer/design-template-gym.md
