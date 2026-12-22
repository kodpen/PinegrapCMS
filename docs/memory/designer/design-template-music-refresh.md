---
name: design-template-music-refresh
description: Music Artist template 2.1.0 (TR37): the Show Calendar and its event page whose places come as dated tickets, fans' star ratings on a release, the home page's Google reviews, its features
---

## What did 2.1.0 add?
- `shows.php`: page `calendar` ("Show Calendar", widget `calendar`: `calendar_view`, every calendar of the site, monthly, Monday first, `event_page_id` `{{tab:calendar_event}}`, its own empty message) with a rising "Your ticket at the door" box linking the tour; page `calendar_event` (widget `calendar_event`: `calendar_event_view`, the starter with its reservation form, out of the sitemap) with a link back. Both public, sections fading in (`_fx`), no `requires`.
- Links: the Tour Dates page ("See the month in the show calendar") and the footer's Tour Dates column ("Show Calendar", after Past Shows). The header is unchanged.
- `releases.php`: the release page's comments carry `'rating' => true`; the template's `$comment_thread` already draws `comment_has_rating` and `comment_rating_input`, so the fans' words show their stars.
- `pages_public.php`: home, after the press quotes, a `div` "Google Reviews" holding only the `google_reviews` widget (the part's only widget): the music look (`pmu-eyebrow`, `pmu-display` rating, `pmu-quote` cards that lift and rise), Google's attribution, all under `has_reviews` ([[google-reviews-widget]]).
- `features`: `forms`, `calendars`, `tickets` ([[design-template-features]]). `commerce` since 2.2.0 ([[design-template-music-school-museum-features]]). Version 2.0.3 → 2.1.0, a fifth highlight.

## Where do tickets come from?
- From a calendar event's reservation: with Tickets on and the shop on, a place bought on the event page comes as a dated ticket with its code ([[commerce/event-tickets-model]]). The template has no ticket product; the Shows collection still links each show's seller (`ticket_url`).
- With the shop off the reservation form cannot sell; the calendar still lays out the month.

## Where do the first events come from?
- From the template's `events` key since 2.2.0: four sample dates while the site has none ([[design-template-music-school-museum-features]]). Otherwise the month shows its empty message.

## Which tests cover it?
- `tests/design_template_music_refresh_test.php` (Google reviews through `tests/helpers/template_threads.php`, the calendar pages and links, release ratings, features and version); the collections, public, main and assembly tests list the new pages, widgets and highlight.

Related: docs/memory/designer/design-template-music.md, docs/memory/designer/design-template-brewery-calendar.md
