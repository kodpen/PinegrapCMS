---
name: design-template-podcast-gifts-alerts
description: Podcast Network 2.2.0: supporter tiers as one shop listing, a one-off gift as a donation, New Episode Alerts (site push) on the newsletter page, Latest Comments on the home
module: designer
---

## Where do the support page's prices come from?
- From the shop. `buy_tiers` lists the one group Supporter Tiers (`support_tiers`); `buy_monthly`, `buy_gift` and `buy_once` are listings of a one-product group each. All show the price and the reference line (`__reference_label`, `__reference_price`). The page writes no price itself, so a change in the shop shows ([[design-template-widget-census]]). Without the shop the words and the contact link stay.

## What is the one-off gift?
- `$one_off_gift` (`parts.php`), SKU `PODCAST-SUPPORT-ONCE`, `'donation' => true`: the listener types the amount in the cart, the price is only the suggestion. It opens no membership. Section `#pd-once` "Give once".

## How does a visitor hear of a new episode?
- The newsletter page's `#notify` section is the palette's Notify Me block (`$notify_me()` in `standard.php`), linked from the footer as New Episode Alerts. It stays hidden until Visitor notifications are on and the browser can take them; the staff send the notification.

## What is Latest Comments?
- `home_comments` on the home: a `comments` widget in `recent` mode, the five newest published comments of the episodes page, each opening its episode. The band has `has_comments`, so it is not there before the first comment. `recent_limit` takes only 5, 10, 20 or 50 (`pg_comments_recent_options()`).

## What else?
- `features`: `commerce`, `forms`, `site_push`. No link to `track_shipment.php`: nothing is shipped.

## Why does the staff photo carry 64 x 64?
- `$optional_image()` takes a last argument `$size` for a round photo, which has no ratio frame: without a width and a height an uploaded photo was drawn at its file's size and pushed the name out of the card (#17766).

## Which tests cover it?
- `design_template_podcast_supporters_test.php` (groups, listings, gift), `…_public_test.php` (latest comments), `…_assembly_test.php` (features, widgets).

Related: [[design-template-podcast]], [[design-template-podcast-subscription-ratings]]
