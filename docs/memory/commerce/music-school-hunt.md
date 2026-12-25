---
name: music-school-hunt
description: Bug hunt of a music school's year (2026-12-25, #20569): a series whose first date is removed, a fixed number of monthly payments nobody was told of; what read clean, what was left
module: event_tickets, order_view
---

## Which story was walked?
- A sandbox shop in euro with buyers in Great Britain: a teacher's weekly lesson dates, a beginners' group and a choir sold as one series, a concert with free seats, lessons paid in ten monthly parts with a lower price for two children, a violin by the month against a deposit, ten lessons as a gift card.

## What was fixed (#20569)?
- **A series whose first date was removed was reminded of the day that does not take place.** The reminder is sent before the first date left, and "Reserved event" in it names the dates from that one on; Remove and Unremove on Edit Event and the API move what already waits (`pg_calendar_event_reserved()`).
- **Ten monthly payments read only "Monthly".** A schedule the product fixes was told nowhere, as if the charge had no end. The order preview, the receipts and My Account print the Payment Schedule box for it (`pg_order_view_schedule_told()`); the cart and Express Order print "Monthly (Number of Payments: 10)" (`pg_order_view_period_told()`). A product without an end still reads "Monthly".
- The order preview and My Account printed the period untranslated beside a translated "Monthly Subtotal".

## What read clean?
- Weekly dates across the clock change keep their hour; the room check sees them.
- Places of a shared series are counted once, also for one who joins later; the last place gone at the checkout takes the line away with the reason. The waiting list of a series with a removed date sends nothing for that date.
- Concert seats stop at the product's Max. Quantity; a ticket for each seat; the check-in list names each date that takes place.
- The lower price for two children on cart, preview, receipt and recurring totals; hire and deposit in one order; the plain text receipt.

## What was left?
- Two children on one line are one subscription of quantity 2: one of them cannot stop alone (issue #20546). Two lines are two subscriptions.
- The seat limit holds inside one order: a family that orders twice gets more.
- After its first date is removed, a link to the event without `recurrence_number` says the event could not be found. The calendars' own links name the date.
- The cart widget has the number of payments as a value of its own; a design that does not place it shows the period alone.
- Not walked: the trial lesson and a late cancel as bookings, the stand-in teacher, the change of teacher in January, a card payment and its monthly renewals, two parents as two accounts, the printed programme, teachers' pay, a pupil turning 18. The neighbouring hunts cover the bookings (`practice-two-months-hunt.md`, `driving-school-hunt.md`).

Tests: `tests/event_ticket_series_test.php`, `tests/order_line_schedule_told_test.php`.

Related: docs/memory/core/campaign-profile-event-end.md, docs/memory/commerce/language-school-hunt.md, docs/memory/commerce/subscriptions-number-of-payments.md
