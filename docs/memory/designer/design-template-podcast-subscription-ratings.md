---
name: design-template-podcast-subscription-ratings
description: Podcast Network 2.1.0 (TR41): the Friend tier renewed monthly as a subscription on the support page, My Subscriptions in My Account, the footer link, star ratings on episode comments, its features
---

## What did 2.1.0 add?
- `$monthly_support` (`parts.php`): "Friend of the Network, Renewed Monthly", SKU `PODCAST-SUPPORT-FRIEND-MONTHLY`, the Friend tier's prices, 31 membership days so a long month leaves no gap between two charges.
- Catalog (`supporters.php`): group `support_monthly` under Supporters with that one product, `'recurring' => array('period' => 'Monthly')` (charged again until cancelled), not shipped.
- Support page: section `#pd-monthly` "Renewed Monthly" between the tiers and What Supporters Get, a search section that fades in (`$fx` + `$fade_in`), with buy box widget `buy_monthly` ("Support monthly") and a contact link that stays without the shop.
- The FAQ "Does my support renew by itself?", the product Details line, the supporters' area Renewal box and the account's Supporters card name the monthly tier.
- My Account (`account.php`): "My Subscriptions" heading and the `subscriptions` section under `has_subscriptions`, before My Orders, as in the gym.
- Footer, For Listeners: "Support Monthly" → `{{page:support}}#pd-monthly`; the section stands without the shop, so the link is never dead.
- Episode page (`episodes.php`): `comments` gets `rating` → true. The podcast's `$comment_thread` already draws the star input under `rating_on` and each comment's stars under `comment_has_rating`. Section label "Ratings and Comments", heading "Rate this episode".
- `features`: `commerce`, `forms`. Version 2.0.3 → 2.1.0, a fifth highlight.

## Why stars on the episodes, not product reviews?
- A listener rates what they hear. The tiers are support, not goods to review. `comments_rating` works on any page's comments (`pg_comments_settings()` reads it from the page row), so the episode record page needs no product.

## When does the monthly tier really renew?
- The catalog's `recurring` key is read by `_pg_tpl_recurring_columns()` (`includes/fn/designer.php`, from the gym's TR19 and the magazine's TR12): `recurring`, `payment_period`, `number_of_payments` 0, `start` 0.
- A real monthly charge needs a payment service with store-run renewals (iyzico, Stripe; [[commerce/subscriptions]]).

## Which tests cover it?
- `design_template_podcast_supporters_test.php`: the group, SKU, prices, `recurring`, 31 days, the `buy_monthly` box placed between the tiers and the gift, `#pd-monthly` searchable and fading.
- `…_collections_test.php`: episode `rating`, star input and stars in the thread. `…_account_test.php`: the subscriptions section. `…_test.php`: the footer link. `…_assembly_test.php`: version, features, five highlights.

Related: docs/memory/designer/design-template-podcast.md, docs/memory/designer/design-template-features.md
