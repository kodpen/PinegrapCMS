---
name: design-template-gallery-calendar-reviews
description: Art Gallery template 1.1.0 (TR15): exhibitions calendar and event page, product reviews with stars, Favourites and its links, Google reviews on the home page, its features
---

## What did 1.1.0 add?
- Page `calendar` (public, "Exhibition Calendar", `exhibitions.php`): widget `exhibition_calendar` (`calendar_view`, starter, `calendar_ids` empty = every calendar of the site, monthly with the week a choice, `event_page_id` `{{tab:event}}`) sliding in (`_fx` slide-up on view), beside a "Coming to an event?" note that fades in; a search section `gl-calendar`.
- Page `event` (public, out of the sitemap): widget `exhibition_event` (`calendar_event_view`, starter) in a fading section.
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`, no `email_page`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page) in section `#gl-reviews` right under `product_detail`, fading in. The gallery's `$comment_thread()` in review words.
- Page `favourites` (`$shop_page`: `requires` ecommerce, noindex, out of search and sitemap) with widget `wishlist` (starter, `login_page_id`, `shop_page_id`, 100 rows) in a fading section ([[wishlist-widget]]).
- `google_reviews` (home, explicit tree, no `requires`) after the testimonials in the "Collector Stories" section: the rating, review cards (fade in), the Maps link and `__google_attribution`, all under `has_reviews` ([[google-reviews-widget]]).
- `features`: `calendars`, `commerce`, `forms` ([[design-template-features]]). Version 1.0.3 → 1.1.0, a fifth highlight.

## Where are they linked?
- Calendar: the footer's Exhibitions column and a "See the Calendar" button in the Exhibitions page header. Not in the header menu: its six items already fill the bar at 1200 px in Turkish.
- Favourites, only while the shop is on (`ECOMMERCE`): the footer's For Collectors column (`$shop_on` in `$footer`, `cards.php`) and the My Account menu (`__my_account_wishlist_url`, `$shop` in `account.php`).

## Why no sample events?
- No Publish set-up makes calendars or events (only `features` and `booking` exist, [[design-template-features]]). An exhibition record is a form record, not a calendar event: the gallery adds its opening nights, talks and tours in Calendars. With no event the month draws its empty message.

## Which tests cover it?
- `tests/design_template_gallery_exhibitions_test.php` (`test_gallery_exhibitions_calendar`), `…_shop_test.php` (`test_gallery_shop_product_reviews`, `test_gallery_shop_favourites`), `…_assembly_test.php` (features, version, `test_gallery_assembly_google_reviews`, `test_gallery_assembly_favourites_links`, the product thread), `…_cards_test.php` (Favourites only in the footer, the calendar link), `…_public_test.php` (its one widget).

Related: docs/memory/designer/design-template-gallery.md
