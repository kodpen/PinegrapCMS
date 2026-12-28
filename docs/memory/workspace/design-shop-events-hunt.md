---
name: design-shop-events-hunt
description: Bug hunt of what an assistant adds to the ready designs' shops, calendars and bookings, as a visitor sees it: mended, read clean, waiting for a decision
---

## What was tried?
- The 57 ready designs on one sandbox in Turkish: a new product and a new variant set in each of their shop groups, new events on the 18 designs that draw a calendar, a room closed for some hours and one switched off in the coworking design; each made through the change writers and looked for as a visitor, lists and event pages at 390 px too.

## Why did a new event stand on two days?
- `ws_change_write_calendar_event()` (`includes/workspace/changes.php`) stored `recurrence_number` 1 with `recurrence` 0. The calendar counts `recurrence_number` alone (`pg_calendar_repeat_count()`), so an event with no repeat was drawn on the next day as well, on every list, feed and day view.
- No repeat is stored as 0 repeats, as the event screen and the Site API do. Test: `tests/workspace_change_event_moved_test.php`.
- Released 2026.4.9 and 2026.4.10 store the 1, for every event made in the Workspace (a card, `/create event`, the drawer); a duplicate of one copies it. No update step mends them.
- To find them: `calendar_events` rows with `recurrence` 0 and `recurrence_number` above 0. To mend one: open it on Edit Calendar Event and save it, which stores 0 repeats.

## What is an assistant told of a new event?
- That it needs `start_time` and `calendar_ids`, that visitors see it only with `published` true (it says so when it leaves that out), and that repeats and reservations are set on the event's own screen (`guide` of `calendar_event`, `ws_change_types()`).

## What read clean?
- A new product is on every list of its group, on the shop page's category, on its own page with its price, and goes into the cart. It stands first in its group (`sort_order` 0), so a list with a limit shows it. Its picture and alternative text are on its page (six designs tried) and on the lists that draw pictures.
- The shop page's search, price and in-stock filters find it, and the variants of a new set by name or by code.
- A calendar of a design shows the events of every calendar. An unpublished event is nowhere.
- Closed hours of a room leave the booking times; a room switched off gives none.
- No list or event page is wider than the screen at 390 px.

## What was decided of what the shops do?
- Architect (2026-12-28): "None (products only)" keeps its meaning on running sites. Most designs draw their shop with such lists, so a new variant set stands on none; its page opens by its address. The person who makes the set is told so. The designs' own lists show it as one item on sites made afterwards, never by an update: #22784, next version.
- Architect (2026-12-28): a new product stays first in its group. Where a list shows one product (Courses, Podcast's support, Magazine's subscribe, Library's About) it takes the place over, and its maker is told on which page.
- Architect (2026-12-28): designs that write a product's price into their text (Zoo's adoption levels, Events "Passes from", the deposits of Travel and Wedding) draw it from the shop on new sites: #22785, next version. The model: `designer/design-template-home-own-prices.md`.

## What waits for a decision?
- No shop list of 25 designs draws a product's picture: right for tickets and memberships, but Bikeshop's bikes, Music's merch, Sports club's kit and Brewery's merch are drawn so too. A new product's picture shows on its own page alone.

Related: docs/memory/workspace/design-collections-hunt.md, docs/memory/workspace/new-product-options-prices-address.md
