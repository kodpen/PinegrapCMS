---
name: design-template-gym-renewal-reviews
description: Gym template 1.2.0 (TR19): Unlimited renewed monthly (the catalog's 'recurring' key), member reviews with stars, Buy a Membership in the footer, subscriptions, features
module: designer
---

## What did 1.2.0 add?
- Catalog (`members.php`): after the three plans, `GYM-UNLIMITED-MONTHLY` "Unlimited, Renewed Monthly": Unlimited's prices, `'recurring' => array('period' => 'Monthly')`, `membership_days` 31 (a long month leaves no gap day between two charges), not shipped. It sits in the Memberships group, so Buy a Membership lists it with the plans.
- Buy a Membership's How It Works: a "Rather not buy every month?" box (`#gy-monthly-renewal`, a search section).
- Product page: `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`, no `email_page`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page, `requires` ecommerce) in a `py-5 border-top` section `#gy-reviews` under `product_detail`, fading in (`$fx`), as Marketplace 1.1.0 ([[design-template-market-reviews-favourites]]).
- My Account: "My Subscriptions" and the `subscriptions` section (pause, resume, cancel forms of [[account-subscription-credit-open-blocks]]) above My Orders, both under `has_subscriptions`.
- Footer's For Members: Buy a Membership (`{{page:memberships}}`) only while `ECOMMERCE` is on; the header and the other shared parts still link no shop page.
- `features`: `commerce`, `forms` ([[design-template-features]]). Version 1.1.3 → 1.2.0, a fifth highlight.

## How does a template product become recurring?
- `'recurring' => array('period' => …, 'payments' => …)` in a catalog product, read by `_pg_tpl_recurring_columns()` (`includes/fn/designer.php`): `recurring` 1, `payment_period` (a name of the product screen's Payment Period list), `number_of_payments` (0 or left out: until cancelled; counts the first order), `start` 0 (first charge on the order day), the schedule not editable by the customer. A period outside the list leaves a plain product.
- Renewals are store-run subscriptions ([[commerce/subscriptions]]): each paid renewal is an order, so `membership_days` extends the membership again; an unpaid one lapses through the membership job.

## What could not be checked?
- No sandbox run: a renewal needs a payment driver that runs subscriptions; without one the product sells like a plan bought once at checkout.

## Which tests cover it?
- `tests/design_template_product_kind_test.php` (`test_tpl_product_recurring_columns`); `…_gym_members_test.php` (the monthly product, footer link, comment ids); `…_gym_assembly_test.php` (version, features, highlights, `product_reviews` thread); `…_gym_test.php` (the footer's link only with the shop).

Related: docs/memory/designer/design-template-gym.md
