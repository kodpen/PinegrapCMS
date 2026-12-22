---
name: design-template-bakery-ratings-workshops
description: Bakery template 1.2.0 (TR22): reviews with stars under every product, the Workshop Calendar page (upcoming dates of the site's calendars) with a page per date, its links and motion, its features
---

## What did 1.2.0 add?
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`, no `email_page` (a page naming the comment e-mail must show no product). Widget `product_reviews` (newest, threaded, max_depth 1, 10 a page, `requires` ecommerce) in a `py-5 border-top` section `#reviews` under `product_detail`, fading in. The bakery's `$comment_thread()` in review words, as the market's.
- Page `workshops` ("Workshop Calendar", `classes.php`, public): widget `workshop_calendar` (`calendar_view`, `calendar_ids` empty = every calendar of the site, `default_view` upcoming, 12 dates, `event_page_id` `{{tab:workshop}}`, starter tree) beside a "Found a date?" card: three steps and the buttons to the classes and the place request.
- Page `workshop` (public, out of the sitemap): widget `workshop_event` (`calendar_event_view`, every calendar, starter tree), then an "Ask for a Place" band to `class_booking` and back to the calendar.
- Version 1.1.4 → 1.2.0; two highlights and the description name the calendar and the reviews.

## Where is the calendar linked?
- The footer's "Orders and Classes" column (after Baking Classes), the classes page under "How a class day goes", and a class's booking card ("See the workshop dates"). The header keeps its six links.

## Where does the motion come from?
- `$class_fade` (fade on view) and `$class_rise` (slide-up, stagger 120) defined in `classes.php` itself: the part tests include `parts.php` and the part alone, so `pages_public.php`'s `$fx`, `$rise` and `$fade_in` are not in scope there. The product's reviews section carries its fade inline for the same reason.

## What is not done?
- The calendar's sample events come from the template's `events` key ([[design-template-events-key]]). A workshop date is not tied to a Baking Classes record; the place request is asked with the date named in it.
- No booking widget: the classes keep their request form ([[booking-templates]]).

## Why does the staff photo carry 64 x 64?
- `$optional_image()` takes a last argument `$size` for a round photo, which has no ratio frame: without a width and a height an uploaded photo was drawn at its file's size and pushed the name out of the card (#17766).

## Which tests cover it?
- `design_template_bakery_classes_test.php` (`test_bakery_classes_workshop_calendar`, the five pages, the widgets), `…_shop_test.php` (`test_bakery_shop_product_reviews`; the year check skips the stars' SVG namespace), `…_assembly_test.php` (the product thread among the comments widgets, its label and stars), `_test_bk_page_keys()`.

Related: docs/memory/designer/design-template-bakery.md, docs/memory/designer/design-template-refresh-rules.md
