---
name: calendar-close-a-day
description: "Close this day" on the Calendars screen: a day's dates removed in slices, one message a buyer for all their dates, what a half-finished closing keeps and how it goes on, the rights, the figures
module: calendar_day_close, calendar_day_close_html, calendar_event_remove
---

## What does "Close this day" do?
- A day of the Calendars screen (month and week) has a "…" menu with it while a removable date begins on that day and is not over. The window lists the day's dates ticked, with hours and reserved places, how many buyers are written to, and the message in each of their languages. "Close the day" is the first write.
- Each ticked date goes as "Remove" takes it, by one function for both, `pg_calendar_event_date_remove()`.
- There is no switch: the buyers are always told. Nothing is refunded; the result lists the orders and whom to call.
- Bookings are not touched: the window and the result count the day's open ones in the viewer's scope, with a link (#22979).

## Which dates belong to a day?
- Those that begin on it, in the site's time zone, over midnight or several days too. With one calendar viewed, that calendar's only, and the window says so.
- What began on an earlier day and still runs (day two of a course) is named under the list with a link and no tick: it stays, nobody is told (#23237).
- An event with one date is listed with a link and no tick: closing never deletes an event. Nor has a date already over.
- A series that shares its places: every holder is told, of this date alone.

## What does a buyer get?
- One message, however many events and orders. With one event it is word for word Remove's; with several, one that names each event with its time and place (`pg_calendar_event_notice_mail_day()`), or a text with the day first (`pg_calendar_event_text_day()`). Customer texts stand in every shipped language pack.

## How does it stand a cut connection or two people at once?
- One `config_text` row a day, `event_day_close_<YYYYMMDD>`: dates still to go, dates taken off, counts, order ids; no address. Every request runs under a named lock of the day; a removal under one of the site, which "Remove" takes too.
- Written before done: the date at hand, then the person at hand. A date found gone on resuming was this closing's. A person found so may have been written to: never again, but staff read them among those to call.
- People go in the order of a salted hash of their address, so an order changed in between moves nobody.
- Messages start once every date is off, without a date put back.
- A line above the calendar names each day left half done ("Go on") or whose result nobody closed ("See the result"). "Done" deletes the row; an unread result goes after a week.

## Who may do what?
- `pg_calendar_day_close_allowed()`, asked on every request: the event's calendar is theirs, and a published event needs the right to publish. Other events are not named, only that some stay.
- Going on and reading the result need the right to every event of the closing, as one message names several.
- Without the right to orders the result shows counts alone.

## What does it cost?
- Sandbox, 65 dates, 2,402 places, 1,502 buyers in four languages, 22,000 order lines: the window opens in 0.6 s with 171 queries (two a date, for its places); all dates go in 0.5 s and 1,837 queries; all messages are queued in 1.2 s and 3,451 queries. Peak of one request without OPcache: 97 MB for the window, 87 for the dates, 93 for the messages; 85 of each is the bare request (confirmed 1, 2026-12-25).
- `pg_calendar_event_notice_text()` looks a name up itself: `pg_tr_data_text()` loads a language's whole wording for an untranslated one (182 MB a slice).
- A request works three seconds and answers (`PG_CALENDAR_DAY_CLOSE_SECONDS`); the window asks for the next.

## What is left?
- An order still being paid is told nothing, as with "Remove".

Tests: `tests/calendar_day_close_test.php`.

Related: docs/memory/commerce/event-changed-notice.md, docs/memory/commerce/event-date-back-notice.md, docs/memory/ui/calendar-event-exception-endpoint.md, docs/memory/ui/calendar-month-screen.md
