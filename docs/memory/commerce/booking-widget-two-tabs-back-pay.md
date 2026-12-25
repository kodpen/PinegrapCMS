---
name: booking-widget-two-tabs-back-pay
description: Booking widget with two tabs of one browser: Back (release) names its time, Pay names its booking and is refused before a charge (state other_window); focus after a taken time
module: booking_deposit_pay
---

## Why must Back and Pay say what they are for?
- The session keeps one hold (`booking_hold`, `booking_hold_slot`) and one open deposit payment (`booking_pay`), the last ones. A request that names nothing acts on what another tab picked since. Confirm has named its time since #18179.

## What does Back do?
- `release` carries `service`, `staff` and `start` of the hold its own tab got (`state.held`), or of the hold whose answer has not come (`holding`, sent by `dropHold()`). `booking_slots.php` gives the hold back only when `pg_booking_confirm_matches()` says that it is the session's; otherwise it still answers `ok` and the other tab's time stays.
- After a refused payment the page is loaded anew, so the answer to `payment` with state `open` carries `hold` (the three values). Without it Back could not name the time, which would stay held until it ran out.
- Two tabs that hold the very same time share one hold: Back in one still gives it back for both.
- Symptom before (#18190): Back in the first tab gave back the second tab's time, and Confirm there said that the time ran out.

## What does Pay do?
- The payment form carries `pg_booking_pay_booking` and `pg_booking_pay_page`. `pg_booking_pay_retry()` asks `pg_booking_pay_form_matches()` before `pg_booking_pay_charge()`.
- Not the open one, or none open any more: nothing is charged, the visitor goes back to the form's own page (`pg_booking_pay_page()`: a path of this site only) and the `payment` question answers once with state `other_window` and the reason. The other tab's payment stays open.
- Pay pressed again for the booking this session has just paid shows its closing words again (`booking_pay_done`), not the refusal. The link that changes the booking (`manage`) stands in the first answer only (`pg_booking_pay_end_first()`).
- The end of a payment forgets the session's hold only when it is that booking's (`pg_booking_pay_forget_hold()`): a time another tab holds by then stays, and Confirm there still books it.
- Symptom before (#18189): the deposit of the other tab's booking was charged; with none open the visitor landed on the home page without a word.

## Where does the focus go when the pressed time was taken?
- To the list of times (`focusTimes()`, `tabindex="-1"`), before the list is emptied and read again; a visitor who has moved the focus elsewhere is left there. It fell to the top of the page before (#18257).

Tests: `tests/booking_slow_line_test.php`, `tests/booking_deposit_pay_test.php`.

Related: docs/memory/designer/booking-widget-cookies-two-tabs.md, docs/memory/commerce/booking-deposit-payment.md
