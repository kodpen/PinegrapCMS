---
name: event-changed-notice
description: "Notify the people who reserved": the e-mail to those holding places when an event is moved, deleted or one of its dates is removed; the switch, who gets it, when, what it says, how it is sent
module: calendar_event_notice
---

## How are the people who reserved told that an event changed?
- By a switch, "Notify the people who reserved", off at the start (#18720): Edit Event (for the save), the Delete question and the question of a date's Remove. It is shown only while places are reserved on dates to come (`pg_calendar_event_places_reserved()`). Without it nobody is mailed.
- API: `notify_reserved`, false when not sent, on `POST /calendars/events/{id}` (body), its `DELETE` (query) and `POST …/delete` (body). Alone it is not a change (422). Without it the answer still says how many places are reserved (`api/api-calendar-reserved-places.md`).
- A change card in the Workspace: the same switch, set by the person who applies it, never by an assistant (`workspace/workspace-change-event-reserved.md`).

## Who gets the e-mail?
- The owners of the orders that function counts: placed, not cancelled, not wholly returned and refunded, on a date not yet over. The address the order's other mails go to (`pg_order_mail_address()`), else its account's, never the cashier's of a counter sale; one message an address, however many orders and dates. An order with no address is told by text, or listed for staff to call: `event-changed-notice-sms.md`.
- One removed date: that date's owners. A series that shares its places (all held on date 0): everyone, and only the missing date is named.
- A whole day closed at once: one message for all of a buyer's dates of it, with no switch (`calendar-close-a-day.md`).

## When does nothing go out, switch on?
- When the start, the end, all day and the place (rooms included) are as before: a new name or description, the same save again, a longer series.
- There is no record of who was told: `pg_calendar_event_notice_before()` reads the event and its holders before the write, `pg_calendar_event_notice_send()` compares after it. So the read stands before the first write, on Edit Event also before the removed dates are cleared.

## What does it say?
- Moved: "Before" and "Now" with time and place, and with both names where the same save renamed the event (a film replaced). Deleted, removed or cut off by a shorter series: this date will not take place. With event tickets on, each order's tickets page. It says to write to the site and promises no refund; none is made.
- Times the event hides are written when the two lines would read the same without them. More than ten dates: a whole series as first to last, a part ends in "…".
- In the language of the newest order. It is about the order, so no marketing consent is asked.
- `get_calendar_event()` does not return `show_start_time` and `show_end_time`: they are read beside it, or every time is missing from the message.

## How is it sent?
- With a scheduled job running every message is queued (`mail_outbox`). Without one, ten go out in the request and the rest wait in Communication › Sends; staff read how many wait (confirmed 1, 2026-12-25).
- The Site Log gets one line an action: how many were told by e-mail and by text, how many not (nothing to reach them by, or the mail server refused). A failure never stops the save.

- Whom to refund after a delete: `order-screen-deleted-event.md`.

## Where are the switches drawn?
- Edit Event: `includes/forms/calendar_event_form.php`, card "Event Location(s)". Delete: the dialog's switch (`ui/confirm-button-panel-dialog.md`). Remove: `ui/calendar-event-exception-endpoint.md`.
- The warning's sentence follows the switch (`pg_calendar_event_reserved_text($places, $told)`).

Tests: `tests/calendar_event_notice_test.php`.

Related: docs/memory/commerce/event-changed-notice-sms.md, docs/memory/commerce/event-changed-after-sale-hunt.md, docs/memory/commerce/event-tickets-page.md
