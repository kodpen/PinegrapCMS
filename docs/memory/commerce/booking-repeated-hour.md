---
name: booking-repeated-hour
description: The hour the clocks repeat in autumn: how a booking's time names which of the two it is (CEST, CET) on pages, mails, SMS and staff screens; the skipped spring hour in the API
module: bookings
---

## How does a booking's time say which of the two hours it is?
- `pg_booking_repeated_zone($moment, $zone)` (`includes/fn/bookings.php`, pure) decides alone: the zone's short name (CEST, CET), or its offset where it has none (+11), for a moment whose clock time comes twice; '' for every other moment, so the rest of the year reads as before, letter for letter.
- `pg_booking_range_zones($start, $end, $zone)` lays it on a range: nothing when neither end lies in a repeated hour; one name at the end when both ends have the same (`1:00 AM – 1:30 AM EDT`); a name on each when they differ (`2:00 AM CEST – 2:00 AM CET`).
- A new place that writes a booking's time takes it from `pg_booking_time_label()`, `pg_booking_message_times()` (customer) or `pg_booking_agenda_time()` / `pg_booking_agenda_range()` (staff), never from `date()`. A customer also reads the zone: `pg_booking_with_zone()`, in `pg_booking.js` `whenText()` (#22980).
- Before (#21232), the zone was named only where two equal labels stood in one list: the closing card, the mail and the manage page of the first hour read `2:00 AM – 2:00 AM`, and once one of the two hours was taken the other was offered as plain `2:00 AM`.

## What does the Workspace calendar show?
- `time` and `until` stay `H:i`: the week view and the sorting read them. A booking's day carries `time_zone` and `until_zone` beside them ('' outside the repeated hour), and `PGWsDates.clock(value, zone)` writes the name after the time. Each names its own time, as the chips write the start alone.

## What does the API do with a time without an offset?
- `start_at` of `POST /bookings` and `start` of `POST /bookings/{id}/move` carry `'real_clock' => true` in the schema: a clock time the site's zone skips in spring is 422 `validation_failed` on that field, code `time_skipped` (`api_time_skipped()`), not an hour later in silence. In the repeated hour the second one is taken, as the parameter's description says; an offset names the other.
- `GET /bookings/slots` answers in UTC, so a caller who sends its starts back meets neither.

## Where do staff read the site's zone?
- In the heading's note on the agenda, New booking and Edit Booking; the bar hides that note under 1024 px. A reader whose own time zone differs from the site's now gets it on the page there (`pg_booking_agenda_zone_note()`).

## What was left?
- `^^booking_start^^` takes a `%%format%%` and is a bare clock time: a mail that uses it beside `^^booking_time^^` has the zone's name from the latter.
- The assistants' free times are clock times too (`ws_ai_agenda_start()`): of the two hours they can propose the second only; the card names it.

Related: docs/memory/commerce/bookings-model.md, docs/memory/commerce/booking-past-midnight.md, docs/memory/api/api-booking-move.md
