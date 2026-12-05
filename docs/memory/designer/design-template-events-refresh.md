---
name: design-template-events-refresh
description: Events template 2.1.0 (TR29): the Events Calendar and its event page, passes that give tickets with a code, the footer link, its features
module: designer
---

## What did 2.1.0 add?
- `events.php`: page `calendar` ("Events Calendar", widget `calendar`: `calendar_view`, every calendar, monthly, `event_page_id` the event page) and `calendar_event` (widget `calendar_event`: `calendar_event_view`, the starter with its reservation form, out of the sitemap). Both public, the section fading in on view (`_fx`); the calendar page ends with the register band.
- Links: the Events page under its list ("See the month in the events calendar"), the calendar back to Events, the footer's Attendees column ("Events Calendar"). The header menu is unchanged.
- `tickets.php`: each pass product carries `'gives_tickets' => true`; the catalog's Details line says the pass comes as a ticket with its code.
- `features`: forms, commerce, calendars, tickets ([[design-template-features]]). Version 2.0.1 → 2.1.0, a fifth highlight.

## Why two kinds of events?
- The meetups on `events` stay records of the Events form with their registration. The calendar shows the site's Calendars events, booked from their page; while Tickets is on each place booked comes as a ticket with its code ([[commerce/event-tickets-model]]).

## When does a pass give a ticket?
- `_pg_tpl_catalog()` turns `gives_tickets` into the product's column through `_pg_tpl_ticket_columns()` when `products.gives_tickets` exists ([[design-template-theatre-refresh]]); without the column the pass is made as before.

## What is not built?
- No sample calendar or calendar event: a template has no key for them, so the calendar shows its empty text until the staff add events under Calendars. The PR names it under "Needs from the designer".

## Which tests cover it?
- `test_events_calendar_page_and_event_page` and the pass check in `test_events_tickets_catalog_and_shop_pages` (`design_template_events_test.php`); features, version and highlights in `test_events_template_offered` (`…_assembly_test.php`).

Related: docs/memory/designer/design-template-events.md, docs/memory/designer/design-template-theatre-refresh.md
