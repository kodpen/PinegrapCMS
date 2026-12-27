---
name: museum-hunt
description: Bug hunt of a month of a museum (#20209): tickets by the half hour, members, a school group, the door, the shop, an exhibition; which ways Pinegrap offers, what was fixed, read clean and left
module: checkout_reserved_events, event_check_in, calendar_event_changed
---

## What was followed?
- A site of the Museum template on a sandbox, euro, Dutch texts with English beside them, the clock moved over February and March 2027: 25 repeating events (an entry every half hour, 40 places), about 1,100 dates with sold tickets.

## Which way is there for tickets by the half hour?
- One repeating event a time ("Entry 10:00", daily but on Mondays, 60 dates), Manage Reservations Separately on, 40 places that its kinds of ticket (adult, child, free) share (`timed-entry-tickets.md`). Late opening is a weekly event of its own. At the hunt an event had one product, so every kind was an event with 40 places of its own.
- An entry with another price from a date on is a second event with a second product.

## What was fixed (PR #20209)?
- The door's list of dates lost today: it took the 500 dates sold last before it dropped the ended ones, and 60 days of 14 entries are more. Now the 500 nearest (`event-tickets-check-in.md`).
- A designed checkout wrote "Adult × 2" and no day or hour, the last screen before paying. It names event, day and hour above the cart when the layout has no `__item_calendar_event` (`pg_checkout_reserved_events_html()`, `includes/fn/checkout_reserved_events.php`). The order page and the receipt had the same fault (#19348, fixed in #20219).
- Edit Event warned that those who reserved must be written to and refunded after a series was only made longer: `pg_calendar_event_moved()`.
- The buyer's PO Number stood on the order and never on the ERP invoice (`erp/erp-invoice-document-pdf.md`).

## What read clean?
- 41 places asked of 40; two buyers paying the last two at once, one on the English page: one order, the other is told. The full page and its waiting line in both languages.
- A member's 10 % on the shop's group only, a book at 9 % and a mug at 21 % beside a ticket at 9 %, shipping on the goods alone.
- The door: a ticket shown twice, one of another entry, one with no dashes typed. A date removed with "Notify the people who reserved".
- 14 March in New York: every entry keeps its clock time, one that lasts to midnight too.

## What was left?
- Built since as timed entry (`timed-entry-tickets.md`): kinds of ticket sharing places, a reserved date moved to another, one closed day over all events, "today" as one choice at the door, a place reserved by staff for a school, fewer pieces on an unpaid order, visitors counted by kind.
- Still no function for: a membership card scanned at the door (its number is typed: `event-check-in-member.md`), a gift membership.
- The site's calendar on a phone wrote a month of 25 entries a day as one page of some 70,000 pixels: the widget's Day with times view shows one day (`designer/calendar-day-with-times.md`).
- A free entry for members is held only by placing its event on a members' page; a membership that ends before the reserved day is not noticed.
- Not tried: a card payment, a refund at a payment service, a mail server, the camera.

Tests: `tests/checkout_reserved_events_test.php`, `tests/event_check_in_test.php`, `tests/calendar_event_changed_test.php`.

Related: docs/memory/commerce/event-tickets.md, docs/memory/commerce/event-day-door-hunt.md, docs/memory/commerce/sports-studio-two-months-hunt.md
