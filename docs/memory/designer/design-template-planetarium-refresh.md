---
name: design-template-planetarium-refresh
description: Planetarium template 1.1.0 (TR40): Sky Calendar and event page, ticket and year-long membership products, product reviews with stars, Google reviews on the home, features
module: designer
---

## What did 1.1.0 add?
- `nights.php`: page `calendar` ("Sky Calendar", widget `calendar`: `calendar_view`, every calendar, monthly, `event_page_id` the event page) and `calendar_event` (widget `calendar_event`: `calendar_event_view`, the starter with its reservation form). Both public, the section fading in (`$fade_in`). Linked from the footer's The Sky column and under the telescope nights list.
- `shop.php`: ticket products carry `'gives_tickets' => true`; membership products `'membership_days' => 365`, so a paid order renews the buyer's membership for a year (`_pg_tpl_product_access()`); the Details line says so.
- Product page: `comments` with `rating`, label Review, signed in, published at once, `email_page` the reply e-mail, `notify_email`; widget `product_reviews` under `product_detail` in a fading `#plm-reviews` section, layout from `$comment_thread`.
- `pages_public.php`: widget `google_reviews` on the home between the moon strip and the News, its whole section under `has_reviews`, the cards rising on view.
- `features`: forms, commerce, calendars, tickets ([[design-template-features]]). Version 1.0.3 → 1.1.0, a fifth highlight.

## When does a ticket product give a ticket?
- `gives_tickets` is written to `products.gives_tickets` only by the catalog helper TR13 (#13464) adds, `_pg_tpl_ticket_columns()`; until it lands the key does nothing and a ticket is the receipt shown at the door.
- A planetarium ticket has no date. A dated ticket comes from a calendar event's reservation while Tickets is on.

## What is not built?
- No sample calendar or event: a template has no key for them, so the calendar shows its empty text until the staff add events under Calendars. Named in the PR (#13503) under "Needs from the designer".
- The header keeps its eight links; the calendar is linked from the footer and the nights page.

## Which tests cover it?
- `tests/design_template_planetarium_refresh_test.php` (features, version, calendar pages and motion, ticket and membership products, product reviews, Google reviews); page and widget lists in the `design_template_planetarium_*_test.php` files.

Related: docs/memory/designer/design-template-planetarium.md
