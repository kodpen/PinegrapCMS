---
name: design-template-zoo-refresh
description: Zoo template 1.1.0 (TR46) and 1.1.1: Zoo Calendar and event page, tickets from reservations, memberships renewing the site membership, gifts, product reviews, Google reviews
---

## What did 1.1.0 add?
- `events.php`: page `calendar` (Zoo Calendar, `calendar_view` starter, every calendar, monthly, `event_page_id` the event page) and `calendar_event` (Event Details, `calendar_event_view` starter with its reservation form, out of the sitemap); both sections fade in (`_fx` fade on view). Events and the calendar link each other.
- Tickets: a calendar event that takes reservations gives a dated ticket with its code while Tickets is on; the calendar's lead says so. The ticket products do not give tickets: `_pg_tpl_catalog()` has no ticket column yet.
- `shop.php`: each membership product carries `membership_days` 365 (`_pg_tpl_product_access()`: a paid order renews the buyer's membership of the site). A fourth group `gifts` (Conservation Gifts): two `donation` products `ZOO-DONATE-FIELD`, `ZOO-DONATE-CARE` (`$zoo_gifts`), listed by `gift_catalog` on the new page `donate` (Give to Conservation, `requires` ecommerce, fades in).
- Product page: `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`; widget `product_reviews` (the zoo's `$comment_thread`, newest, threaded, max_depth 1) in a fading section `#zoo-reviews` under `product_detail`. No `email_page` on a product page.
- `pages_public.php`: widget `google_reviews` placed on the home between Events and News; its tree is a whole section under `has_reviews`, so a site without Google Reviews set up draws nothing there.
- `features`: `forms`, `commerce`, `calendars`, `tickets`, and `maps` since 1.2.0 ([[design-template-features]]). Version 1.0.2 → 1.1.0, a fifth highlight.

## What did 1.1.1 fix (#14234)?
- Shop cards bind their line to the product's `__description` (a `div`, rich text), so each ticket, membership, adoption and gift shows its own words; before, every card repeated the sample's line.
- The catalog's Details lines gained one for the conservation gifts.

## Where are they linked?
- Footer: Your Visit links Zoo Calendar; Get Involved links Give to Conservation only while the shop is on when the template opens (`$shop_on` in `$footer`, `cards.php`). Every other shop page stays unlinked from the shared parts, as before.

## Why does the staff photo carry 64 x 64?
- `$optional_image()` takes a last argument `$size` for a round photo, which has no ratio frame: without a width and a height an uploaded photo was drawn at its file's size and pushed the name out of the card (#17766).

## Which tests cover it?
- `design_template_zoo_events_test.php` (`test_zoo_events_calendar`), `…_shop_test.php` (four groups, membership renewal, donation kind, `test_zoo_shop_reviews_and_gifts`), `…_public_test.php` (`test_zoo_public_google_reviews`, the home's order), `…_cards_test.php` (the footer's guarded gift link), `…_assembly_test.php` (the product thread, five highlights).

Related: docs/memory/designer/design-template-zoo.md
