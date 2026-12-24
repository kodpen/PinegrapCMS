---
name: museum-hunt
description: Bug hunt of a month of a museum (#20209): tickets by the half hour, members, a school group, the door, the shop, an exhibition; which ways Pinegrap offers, what was fixed, read clean and left
module: widgets_order_told, event_check_in, calendar_event_changed
---

## What was followed?
- A site of the Museum template on a sandbox, euro, Dutch texts with English beside them, the clock moved over February and March 2027: 25 repeating events (an entry every half hour, 40 places), about 1,100 dates with sold tickets.

## Which way is there for tickets by the half hour?
- One repeating event a time and kind of ticket ("Entry 10:00", daily but on Mondays, 60 dates), Manage Reservations Separately on, 40 places, each with one product. Late opening is a weekly event of its own. Every kind (adult, child, free) is an event with places of its own: one event has one product, so the kinds do not share 40 places.
- An entry with another price from a date on is a second event with a second product.

## What was fixed (PR #20209)?
- The door's list of dates lost today: it took the 500 dates sold last before it dropped the ended ones, and 60 days of 14 entries are more. Now the 500 nearest (`event-tickets-check-in.md`).
- A designed checkout, order page and receipt e-mail wrote "Adult × 2" and no day or hour (#19348). They name event, day and hour above the order when the layout has no `__item_calendar_event`, `__item_event_name` or `__item_event_date` (`pg_order_reserved_event_lines()`, `pg_checkout_reserved_events_html()` in `includes/fn/widgets_order_told.php`). A cancelled order and a date off the calendar are not named.
- Edit Event warned that those who reserved must be written to and refunded after a series was only made longer: `pg_calendar_event_moved()`.
- The buyer's PO Number stood on the order and never on the ERP invoice (`erp/erp-invoice-document-pdf.md`).
- Beside the story: a new site with a design template could not be installed (`countries` read in a database that was still empty): `pg_design_template_for_store()`.

## What read clean?
- 41 places asked of 40; two buyers paying the last two at once, one on the English page: one order, the other is told. The full page and its waiting line in both languages.
- A member's 10 % on the shop's group only, a book at 9 % and a mug at 21 % beside a ticket at 9 %, shipping on the goods alone.
- The door: a ticket shown twice, one of another entry, one with no dashes typed. A date removed with "Notify the people who reserved".
- 14 March in New York: every entry keeps its clock time, one that lasts to midnight too.

## What was left?
- No function for: kinds of ticket sharing places, a reserved date moved to another, one closed day over all events, "today" as one choice at the door, a membership card or number at the door, a gift membership, a place reserved by staff for a school, fewer pieces on an unpaid order, visitors counted by kind.
- The site's calendar on a phone writes a month of 25 entries a day as one page of some 70,000 pixels.
- A free entry for members is held only by placing its event on a members' page; a membership that ends before the reserved day is not noticed.
- Not tried: a card payment, a refund at a payment service, a mail server, the camera.

Tests: `tests/reserved_events_told_test.php`, `tests/event_check_in_test.php`, `tests/calendar_event_changed_test.php`.

Related: docs/memory/commerce/event-tickets.md, docs/memory/commerce/event-day-door-hunt.md, docs/memory/commerce/sports-studio-two-months-hunt.md
