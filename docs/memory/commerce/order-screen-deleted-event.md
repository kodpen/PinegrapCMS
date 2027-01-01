---
name: order-screen-deleted-event
description: What an order line prints for a calendar event that was deleted, or whose date was taken out of its series, on View Order (#18561), Print Order, the receipts and the customer's order page (#20278)
module: order_view, calendar_event_changed, calendar_event_orders
---

## What does an order line say once its calendar event is deleted? (#18561)
- "This event date is no longer on the calendar." in the line's grey text, where the event's name and time stood. Before, the place was blank and the order read like one for an ordinary product.
- `order_items` keeps only `calendar_event_id` and `recurrence_number`, so the name of a deleted event cannot be printed.
- A date taken out of a series, or cut off by a shorter one, keeps the name and time and adds the sentence.

## And Print Order, the receipts and the customer's order page? (#20278)
- The same sentence: `pg_calendar_event_order_line()` (`calendar_event_changed.php`) gives these pages the event with it, in place of a deleted event's name or after the time of a removed date. The layouts read `calendar_event` as before, a site's own copy too.
- A designed order page and its receipt e-mail say it as well: `pg_order_view_told_events()` and `pg_sw_entity_order_line_event()` read the event through that function (#20674).
- Before, they read the name of an event that was not there: a blank line, "Tour - -," in the plain text receipt, two PHP warnings a line.

## How does staff find the orders of a deleted event? (#20278)
- The delete names them: "Orders that held places on the deleted event: #1005, #1006." on the Calendars screen (30 at most) and all of them in the Site Log, with or without the e-mail to the holders.
- `pg_calendar_event_orders_reserved()` reads the numbers before the event goes, `pg_calendar_event_orders_kept()` writes them. Edit Event, the API and a change approved in the Workspace all do so, the API only in the log. Only dates still to come count.
- On a card in the Workspace who pressed Apply reads the sentence, others by their right to orders (`workspace/workspace-change-said-by-right.md`, #24323). Before, the card asked to refund the orders and named none.
- Before, the screen asked to refund their orders and no list, search or guest list could find them any more.
- A single date removed from a series keeps its guest list on Ticket check-in.

## Where is it decided?
- `pg_calendar_event_date_gone_now()` (`includes/fn/calendar_event_changed.php`), the rule of the tickets page and the reminders. An event that is only unpublished is not gone.
- `pg_order_view_line_event()` writes the text for both line lists of `view_order.php` (lines with and without an address).
- The tickets page's sentence goes on "Please contact us about your ticket."; it is meant for the holder, so the order screen has its own text.

Tests: `tests/order_view_rows_test.php`, `tests/calendar_event_order_line_test.php`, `tests/calendar_event_orders_test.php`. Related: event-changed-after-sale-hunt.md, event-tickets-page.md
