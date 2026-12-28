---
name: booking-payment-waiting-mark
description: Booking page opened at its plain address with a deposit still unpaid: the browser's mark pg_booking_payment, the waiting request, the line after the hold, Back reading the times again
module: booking_deposit_pay
---

## How does the page know that a payment waits?
- The page is the same for everyone (page cache), so the browser remembers: `localStorage.pg_booking_payment` = `{service, staff, start, until}`, `until` in milliseconds, the policy's hold minutes from now (`Widget.prototype.wait()` in `assets/js/pg_booking.js`).
- Set when the details are answered with the payment, and again when Pay is pressed: the charge begins the hold anew.
- Taken away (`endWaiting()`) by Back for its own time only, by a new hold, by the answers `done`, `expired`, `none`, and when `until` has passed.
- Symptom before (#22292, PR #22290): a visitor who closed the payment service's page and opened the booking page from the menu saw no payment, and their own time missing from the day.

## What does the plain opening do?
- With a live mark whose service the widget offers it posts `{"action":"payment","waiting":true}` once and draws the payment, as with `#pg-booking-payment`. Without a mark no request is made (architect's rule for #22292).
- The visitor did not ask for it: no focus move, no scroll, no error when the request fails, the address unchanged. A time picked before the answer wins.
- `pg_booking_pay_state_request(true)` answers `none` once the hold ran out, and leaves the refusal said once for the way back.

## What does the payment say after the hold ran out?
- With the fragment it still opens; `pg_booking_pay_line()` names the time, says it is no longer kept and that Pay tries to keep it again before a charge. It said "Your time is kept while you pay" before.

## What does Back from the details read again?
- The month (quietly) and the day's times: a time given back meanwhile is free again. The calendar's `days()` (`pg_datetime.js`) keeps a picked day that is still free; it lost its highlight on every re-read before.

## Tested?
- `tests/booking_slow_line_test.php` (the script in Node), `booking_deposit_pay_test.php`, `booking_calendar_months_test.php`. Walked on a sandbox with made-up PayTR keys, Pay stopped in the browser.

Related: docs/memory/commerce/booking-deposit-payment.md, docs/memory/commerce/booking-widget-two-tabs-back-pay.md
