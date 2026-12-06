---
name: design-template-sportsclub-refresh
description: Sports Club 2.1.0 (TR44, #13502): trial session booking page, club calendar and event page with tickets, product reviews with stars, features and booking key
---

## What did 2.1.0 add?
- `book_online` "Book a Trial Session" (`registrations.php`): the booking widget `booking_slots` (`regionType` booking, starter tree) in a card, beside "Rather ask first?" linking `trial` and a "Good to bring" list. Its section `sp-book-trial` is a search section and fades in (`_fx` fade on view).
- The `trial` page's side column starts with "Pick a free session now" linking `book_online`; the footer's The Club column links it.
- `calendar` "Club Calendar" and `calendar_event` "Event Details" (`events.php`): `calendar_view` (every calendar, monthly, Monday first, `event_page_id` the event page) and `calendar_event_view`, both starter trees, both sections fading in. Club Events and the calendar link each other; the footer's Match Day column links the calendar.
- Tickets: no product of its own. A calendar event's reservation gives a dated ticket with a code while Tickets is on; the calendar's lead says so.
- Ratings: the `product` page's comments take `rating` (label Review, signed in, published at once, the club told by e-mail, no e-mail page); `product_reviews` (newest first, threaded, one answer, 10 a page, `requires` ecommerce) sits under the product in a `#reviews` section that fades in. Drawn with the template's own `$comment_thread`.

## What does Publish set up?
- `features`: forms, commerce, calendars, tickets.
- `booking`: "Trial training session" 90 min and "Youth taster session" 60 min, both free; the publisher's hours Monday to Thursday 17:00 to 21:30, Friday 17:00 to 20:30, Saturday 09:00 to 12:00, near the teams' training nights.

## What is still missing?
- The calendar opens empty: a template has no key for sample calendars or events, so the staff add them under Calendars (named under "Needs from the designer" in #13502, as theatre's TR13 did).
- Turkish: "trial" reads "seçme" (the registrations test checks it), so the booking page is "Seçme Antrenmanı Ayırtın".

Related: docs/memory/designer/design-template-sportsclub.md, docs/memory/designer/design-template-booking.md, docs/memory/designer/design-template-features.md
