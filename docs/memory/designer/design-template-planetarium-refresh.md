---
name: design-template-planetarium-refresh
description: Planetarium template 1.1.0 (TR40): Sky Calendar and event page, ticket and year-long membership products, product reviews with stars, Google reviews on the home, features
module: designer
---

## What did 1.1.0 add?
- `nights.php`: page `calendar` ("Sky Calendar", widget `calendar`: `calendar_view`, every calendar, monthly, `event_page_id` the event page) and `calendar_event` (widget `calendar_event`: `calendar_event_view`, the starter with its reservation form). Both public, the section fading in (`$fade_in`). Linked from the footer's The Sky column and under the telescope nights list.
- `shop.php`: ticket products carry `'gives_tickets' => true`; membership products `'membership_days' => 365`, so a paid order renews the buyer's membership for a year (`_pg_tpl_product_access()`); the Details line says so.
- Product page: `comments` with `rating`, label Review, signed in, published at once, `notify_email`; widget `product_reviews` under `product_detail` in a fading `#plm-reviews` section, layout from `$comment_thread`.
- `pages_public.php`: widget `google_reviews` on the home between the moon strip and the News, its whole section under `has_reviews`, the cards rising on view.
- Version 1.0.3 → 1.1.0, a fifth highlight.
- The calendar's sample events come from the template's `events` key ([[design-template-events-key]]).

## When does a ticket product give a ticket?
- `_pg_tpl_ticket_columns()` (TR13, #13464) writes `products.gives_tickets = 1` when the column exists; a paid ticket then carries its code while Tickets is on.
- A planetarium ticket has no date. A dated ticket comes from a calendar event's reservation while Tickets is on.

## What is not built?
- The header keeps its eight links; the calendar is linked from the footer and the nights page.

## Why is the first cloud step "Clear sky" and not "Clear"?
- "Clear" is the word of a button that empties a field, so every language translated the sky as an order: "Temizle" in Turkish. A template word that is also a button's word gets its own text.

## Which tests cover it?
- `tests/design_template_planetarium_refresh_test.php` (features, version, calendar pages and motion, ticket and membership products, product reviews, Google reviews); page and widget lists in the `design_template_planetarium_*_test.php` files.

Related: docs/memory/designer/design-template-planetarium.md
