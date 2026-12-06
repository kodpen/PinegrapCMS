---
name: design-template-brewery-calendar
description: Craft Brewery template 2.1.0 (TR23): the calendar page of tastings and events with its event page, the home page's Google reviews, its features; what a site made from it still has to add
---

## What did 2.1.0 add?
- `calendar` (public, "Tastings and Events Calendar") with the `calendar` widget: `calendar_view`, monthly, Monday first, every calendar of the site (no `calendar_ids`), `event_page_id` `{{tab:calendar_event}}`, its own empty message. Under it a Private Tastings box links `book_online`, and a line links `events`.
- `calendar_event` (public, out of the sitemap) with the `calendar_event` widget (`calendar_event_view`). Both widgets keep the editor's layout (`'tree' => 'starter'`); the page wraps each in a node with `$fade_in`, and the tasting box rises.
- Links: the events page ("See the month in the calendar") and the footer's Visit Us list ("Calendar", after Events).
- Home: after the guests' reviews, a `div` named "Google Reviews" holding only the `google_reviews` widget (in `pages_public.php`, its only widget). Its tree is the brewery's own: the `$section_header` look with the rating in `pbw-display`, review cards as the testimonial figures (`rounded-4`, `pbw-quote`), the time linking the review, Google's attribution, all under `has_reviews` ([[google-reviews-widget]]).
- `features`: `forms`, `calendars` ([[design-template-features]]). Not `commerce`: the template stands without the shop.

## Where do the calendar's events come from?
- From Calendars, where the brewery adds its tastings and events. The installer makes no calendar event, so a new site shows an empty month with the empty message until one is added.
- The taproom events (`events`, `event`, the Taproom Events collection) stay as they were: the calendar does not read them.

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. Opening the template again brings the new pages.

## Which tests cover it?
- `tests/design_template_brewery_refresh_test.php`: the Google reviews through `tests/helpers/template_threads.php`, the calendar widgets' settings, pages and links, the features and the version. The part tests list the new pages and widgets.
