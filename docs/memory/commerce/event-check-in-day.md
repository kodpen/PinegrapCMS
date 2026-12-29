---
name: event-check-in-day
description: Ticket check-in for the whole day (TT4): the choice "Today, all entries", the strip "Entries of the day", early and late, the day that changes while the page is open
module: event_check_in_day
---

## What does "Today, all entries" do at the door?
- First choice of the date select on Ticket check-in (`event_check_in.php`), as `d-<YYYY-MM-DD>`, shown when a sold date that begins today is among the events this member of staff may check in. The page still opens with nothing chosen, or with `?pick=`.
- It passes a ticket of any such date. The right is judged on the ticket's own event at every scan (`pg_check_in_allowed()`), never from the list drawn. A ticket product has no date and is no part of it; a person with commerce rights alone has no day.
- The marking is the one conditional UPDATE; a series ticket is entered on today's date of its series.

## Which dates are today's?
- Those that begin on the site's day, in its time zone. A date of several days counts on its first day. One that began yesterday evening and still runs is its own choice, and its ticket is told its date.
- An event has at most one date a day, so the event's id names the entry (`pg_check_in_day_entries()`, once a request).
- A date taken off the calendar is not in the day; its ticket is told its date and that it was taken off.

## What do "Early" and "Late" say?
- A second pill on the answer, before the entry's start or after its end (`pg_check_in_day_timing()`). The hour never refuses a ticket. The line names the entry's hour, and the event where several begin at that hour.
- "Admits 1 person" or "Admits 4 people" comes from `pg_check_in_admits_text($ticket)`: the places the ticket took at its sale (`order_items.piece_places`), else those its kind takes now; one person where it takes none. The counts are still tickets, not people.

## What is "Entries of the day"?
- Under the scan box, one small counter an entry: hour, in / sold. It scrolls in itself, opens at the entry of now (framed, `aria-current="time"`) and follows each scan and undo; other phones' scans come with the 15 s refresh.
- Text hidden for the eye inside a scrolling box needs `position-relative` on the box: without it the hidden texts stood on the page and made it 4,000 px wide.

## What else works for the whole day?
- The guest list, filters, search, file and "without a ticket"; each row and the file's first column name the entry's hour.

## What happens at midnight?
- The day shown is sent with each request. It is judged by that day while it is today or one of its entries still runs, and the page then also offers the new day.
- After that the server answers 409 with code `day`, and the page shows "The day has changed" with the button "Show today's entries".

## What does it cost?
- 60 entries a day, 104,000 tickets (measured 2026-12-25): scan 20 ms, strip refresh 18 ms and 3 KB, list or search 31 to 34 ms and 10 KB, 24 to 34 queries in all. 14 entries, 24,000 tickets: 12 to 18 ms. The strip is one grouped read on `event_tickets.idx_event`.
- Opening the page: the date select reads its dates together, about ten queries however many there are, 3 or 4 of them the day's (`event-check-in-dates-together.md`).

Tests: `tests/event_check_in_day_test.php`.

Related: docs/memory/commerce/event-check-in-dates-together.md, docs/memory/commerce/event-tickets-check-in.md, docs/memory/commerce/event-check-in-list.md, docs/memory/commerce/event-check-in-member.md
