---
name: design-template-news-features
description: News Portal 1.5.0: My Subscriptions in My Account, the reference price line on the plan cards, recent comments and an ad zone on the front page, and what was left out
---

## What did 1.5.0 place?
- My Account: "My Subscriptions" (`has_subscriptions`, section `subscriptions`) above My Orders: the reader pauses, cancels or changes the card there.
- The plan card on Subscribe: under the price, the reference price line (`__reference_label`, `__reference_price`), left out when the product has none ([[product-reference-price-storefront]]).
- Front page, side column of Latest news, above Follow Us: `recent_comments`, the Comments widget in `recent` mode over the article page, five newest published ones; a row opens the article at the comment. "No comments yet." while there is none.
- Front page, between Category Columns and Latest news: `ad_zone`, an Ad Region widget. `ads` is in `features`, so Publish switches the ads on.

## Why does a new site show no ad?
- Nothing in Publish makes an ad region, so the widget ships with an empty region name. The operator makes a region and its ads in the panel and picks it in the widget's settings. The whole band hangs on `has_ads`: until then the page keeps no empty space.

## Why do the ad arrows stand above the ads and not over them?
- Bootstrap's carousel arrows are white on a light scheme and dark on a dark one. An ad narrower than the band left them white on white, and in the dark scheme they sank into the ad. They are filled buttons on the "Advertisement" line, shown with `has_several_ads` only.

## Why does a comment inserted by hand not show in the recent list?
- The list is read through `submitted_form_info.newest_comment_id`, which the comment form writes. Sample rows put straight into `comments` need that row too.

## What was left out?
- The guest order tracking page: the plans are not shippable, so nothing is ever tracked.
- Sample events: the template has no calendar.

## Which test covers it?
- `tests/design_template_news_features_test.php`.
