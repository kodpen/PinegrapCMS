---
name: design-template-brewery-club-tickets
description: Craft Brewery 2.2.0: the Beer Club term renewed every three months, tasting tickets with a code, sample calendar events, why the shop is switched on.
module: designer
---

## Which Beer Club term renews by itself?
- `quarter_renewed` in `$club_terms`: "Beer Club, Renewed Every Three Months", `recurring` Quarterly with `membership_days` 92, so each payment also extends the members' area. The other terms are bought once. The customer cancels it under My Subscriptions in My Account.
- A site that already has the Beer Club group does not get it: `_pg_tpl_catalog()` fills only a group it makes.

## How is a tasting sold?
- The `tastings` group (`$tasting_tickets`: a guided flight, a beer and food pairing) with `gives_tickets`: the buyer gets a ticket with a code by e-mail, good on any evening the taproom is open, checked at the bar. The shop page lists them under Tasting Tickets (`tasting_catalog`). A private tasting is still booked on `book_online`.

## Where does the buyer find the tickets again?
- My Account lists them under My Tickets, above My Orders (2.2.13, #20805). The heading and the list leave the page of a member without tickets.
- Its cost: no query more; 50 orders with tickets add about 21 KB to the page, and the list stops at 50 (`PG_EVENT_TICKETS_ACCOUNT_LIMIT`).

## Which sample events does the calendar open with?
- Four (`events` key, calendar "Taproom Calendar"), only on a site with no calendar event to come.

## What does Publish switch on?
- `features`: forms, calendars, commerce, maps, tickets. The shop is on from the first day, so packs, tickets and terms can be bought; its pages keep `requires => ecommerce`.
- The footer links "Track Your Shipment" while the shop is on: beer and glassware are posted.

## Which tests cover it?
- `tests/design_template_brewery_shop_test.php` (groups, tickets, the renewed term), `…_refresh_test.php` (features, version, events).

Related: docs/memory/designer/design-template-brewery.md, docs/memory/designer/design-template-brewery-calendar.md
