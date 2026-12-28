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
- A new product is on every list of its group, on the shop page's category, on its own page with its price, and goes into the cart. It stands first in its group (`sort_order` 0), so a list with a limit shows it.
- A calendar of a design shows the events of every calendar. An unpublished event is nowhere.
- Closed hours of a room leave the booking times; a room switched off gives none.
- No list or event page is wider than the screen at 390 px.

## What stays as it is until somebody decides?
- A list whose Group navigation is "None (products only)" shows no variant set, as its name says. Most designs draw their shop with such lists (Music's merch, Sports club's kit shop), so a new variant set stands on none of them; its own page opens by its address. A shop page with drill-down shows it.
- A group that stands for one buy button (Courses, Podcast's support, Magazine's subscribe, Library's About) shows its first product alone: a product added to it takes the button over.
- Some designs write a product's price into their text (Events "Passes from", Zoo's adoption levels, Coworking's spaces, Travel's and Wedding's deposit): a changed price leaves them behind. How the others draw it: `designer/design-template-home-own-prices.md`.

Related: docs/memory/workspace/design-collections-hunt.md, docs/memory/workspace/new-product-options-prices-address.md
