---
name: travel-agency-tours-hunt
description: Bug hunt of a travel agency's group tours (2026-12-24, #20278), from the booking for four to the called-off departure and the guest list: how it goes today, fixed, read clean, left
module: calendar_event_orders, calendar_event_changed, calendar
---

## Which way was walked?
- On a sandbox, English and Turkish, 390 and 1440 px, on the classic pages: departures of five days with 30 places as calendar events, tickets on; a booking for two adults, a child and one in a single room; a school that asked for 28 places of 27; a departure moved by a day, one called off, a date taken out of a series; the waiting list; the guest list on a phone, on paper and as CSV.

## How does an agency sell a tour today?
- A departure is a calendar event with a product; names, birth dates, room and food are the product's form, one per piece.
- An event sells one product. A child's price is a second event with places of its own, so 30 places are split by hand, there are two guest lists and a move is made and mailed twice. The single-room supplement and the insurance are products beside it, tied to no traveller.
- The guide's and the hotel's list (phone, room, food, no price) is a submitted form per traveller made by the product's "Submit Form": `two-day-conference-hunt.md`. The guest list on Ticket check-in has names only. This hunt did not try the submitted forms.
- A deposit and the rest: two orders, or an ERP invoice with receipts (`erp/erp-order-part-payment.md`).
- An event can be reserved until its end: a tour that has left is still sold unless Accept Reservations is switched off.

## What was fixed (#20278)?
- A deleted departure's orders could not be found any more, though the screen asked to refund them: the delete names them (`order-screen-deleted-event.md`).
- Print Order, the receipts and the customer's order page had a blank line for it: they say that the date is no longer on the calendar.
- The upcoming list headed next year's departures without a year (`ui/calendar-upcoming-running-events.md`).
- Each cart with a product in no product group, as a tour's place is, wrote a PHP warning in `get_cross_sell_items()`.

## What read clean?
- The cut to the places left, the four names on cart, checkout, receipt, tickets and order; the range of days on every page and in the mails.
- The move: old and new time in the mail, the same tickets, the order's new date. A cancelled order frees its places and mails the waiting list.
- Reorder leaves a called-off date out and says so. No sideways scroll at 390 px.

## What was left?
- Needs a decision: several products (prices) on one event's places; an end of booking before the start; the notice of a change by SMS; a message counted from an event's end (a profile knows only the start, so "after" a five-day tour begins on its first day).
- Which of the four a refund means (#19160). A traveller's name is corrected on View Order (`order-line-answers-edit.md`).
- Not walked: a card payment, the deposit and the rest, an agent's commission, reviews and photos for travellers, erasure of birth dates, the year's figures, the designed event page.

Tests: `tests/calendar_event_orders_test.php`, `tests/calendar_event_order_line_test.php`, `tests/calendar_upcoming_running_test.php`, `tests/cross_sell_items_test.php`.

Related: docs/memory/commerce/event-changed-after-sale-hunt.md, docs/memory/commerce/event-tickets.md, docs/memory/commerce/personalised-goods-hunt.md
