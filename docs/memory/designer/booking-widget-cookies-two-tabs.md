---
name: booking-widget-cookies-two-tabs
description: Booking widget with cookies blocked (told before a time is held, code cookies) and with two tabs open (confirm books only the time its form shows, code other_window)
module: widgets_booking
---

## What does a visitor with cookies blocked read?
- That cookies are needed, when they press a time: `hold` answers `{ok: false, error: 'cookies', message}` with the words of `pg_session_refusal_message()` and holds nothing. The free days and times are shown to everyone.
- The script tries to write a cookie and sends `cookies: false` with `hold` when it cannot read it back; the server refuses only when it says so **and** no cookie came (`pg_booking_cookies_refusal()`), because a first request may come without one. The same rule as `add_to_cart.php`.
- `confirm` without any cookie is refused with the same code and no word from the script: it follows a hold, whose answer set the session's cookie.
- The widget's status line stands under the times, off the screen on a phone: a refusal of a hold, and the reason said over times read again, scroll it into view (`tell()` in `pg_booking.js`).
- Symptom before (#18037): every time ended in "the time we kept for you ran out", and each try left a hold behind that took the time off the list until it ran out.

## What happens with two tabs open?
- The session keeps one hold, the last one. `confirm` carries `service`, `staff` and `start` of the time its own form shows, and `pg_booking_confirm_matches()` compares all three with `booking_hold_slot`; one that is missing does not match.
- When they differ: `error: 'other_window'`, nothing is booked, the other tab's hold stays, and the widget goes back to the day's times, read again, with the reason above them. It is said before the fields are checked.
- A confirmation sent again for a booking just made still gets that booking, also while another tab holds a time (`pg_booking_confirm_repeats()` is asked first).
- Symptom before (#18147): Confirm in the first tab booked the time picked in the second and said it was done.
- The meeting link's page asks the same with `pg_booking_link_form_matches()`; that one reads a posted text and the start only, so the widget has its own.

## What do Back and Pay do with two tabs open?
- They name their own time and booking too, and leave the other tab's alone (#18396): `docs/memory/commerce/booking-widget-two-tabs-back-pay.md`.

Tests: `tests/booking_slow_line_test.php`.

Related: docs/memory/commerce/booking-widget-two-tabs-back-pay.md, docs/memory/designer/booking-widget-confirm.md, docs/memory/platform/visitor-blocks-cookies-hunt.md, docs/memory/commerce/booking-link-page.md
