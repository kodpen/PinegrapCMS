---
name: booking-widget-says-once
description: Booking widget writes each sentence once on the screen (#23617): held time and closing words in their own part, the copy for screen readers hidden, the status line only when the part is left out
module: widgets_booking
---

## Where does the visitor read the held time and the closing words?
- In the parts `booking_summary` and `booking_done`, once. `sayIn()` in `assets/js/pg_booking.js` writes the status line only when the part is missing or not on the screen (a design may leave it out, or put it into another step).
- Symptom before (#23617): "{time} is kept for you for 10 minutes." and the closing words stood twice, in their part and on the status line, which is drawn as well as read out.
- Refusals, "Free times on …", loading and sending stay on the status line, seen and read out (`say()`, `tell()`).

## Where do the day and the hour stand on the last step?
- Under the closing words, on a line of their own in `booking_done`, for a booking and for the way back from the payment (`close(answer, when)`). They stood only in the status line's copy before.

## How does a screen reader hear it?
- From a live region the script adds to the widget when it starts (`data-pg-booking-voice`), hidden with `visually-hidden` and the same rules inline, for a site without Bootstrap's CSS. It is emptied after a few seconds, so a reader walking the page does not meet the sentence again.
- The design's own status element is never hidden: its classes and inline style are left alone, so no saved design needs a change.
- The canvas draws the day under the closing words too (`_sdBookingSectionHtml()`).

## When do old sentences leave?
- `forget()` takes the change link away and empties both parts, in that order (emptied first, the link has no parent any more and the script stops): on Back from the details, when the time is lost, and when a service or a new time is chosen. Every `say()` empties the hidden region too.

Tests: `tests/booking_slow_line_test.php`.

Related: docs/memory/designer/booking-widget-confirm.md, docs/memory/designer/booking-widget-cookies-two-tabs.md, docs/memory/designer/booking-widget-open-parts.md
