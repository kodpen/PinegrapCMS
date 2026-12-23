---
name: order-screen-deleted-event
description: What a line of View Order prints for a calendar event that was deleted, or whose date was taken out of its series (#18561)
module: order_view
---

## What does an order line say once its calendar event is deleted? (#18561)
- "This event date is no longer on the calendar." in the line's grey text, where the event's name and time stood. Before, the place was blank and the order read like one for an ordinary product.
- `order_items` keeps only `calendar_event_id` and `recurrence_number`, so the name of a deleted event cannot be printed.
- A date taken out of a series, or cut off by a shorter one, keeps the name and time and adds the sentence.

## Where is it decided?
- `pg_calendar_event_date_gone_now()` (`includes/fn/calendar_event_changed.php`), the rule of the tickets page and the reminders. An event that is only unpublished is not gone.
- `pg_order_view_line_event()` writes the text for both line lists of `view_order.php` (lines with and without an address).
- The tickets page's sentence goes on "Please contact us about your ticket."; it is meant for the holder, so the order screen has its own text.

Tests: `tests/order_view_rows_test.php`. Related: event-changed-after-sale-hunt.md, event-tickets-page.md
