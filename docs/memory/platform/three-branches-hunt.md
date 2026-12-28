---
name: three-branches-hunt
description: Bug hunt of a business with three branches (#19083): map cards, "Near me" and bookings past midnight fixed; what read clean; the four issues it opened
module: place_list, bookings
---

## What was walked?
- On a sandbox with the Car Rental template's desks as the branches: one closed on Mondays (hours typed a line per day), one open until 02:00, one with two phone numbers; the page that lists them, "Near me" with the map on, a refused and a failed list, three stock locations with one switched off, a booking across midnight, a form's choice with a branch's address.

## What was fixed?
- The block's sample cards stood in the published page, a refused list read as an empty one, hours ran into one line, a phone link joined two numbers or kept `(0)`: `place-list-cards.md`.
- "Near me" moved the map to the visitor with no branch in sight: `place-list-cards.md`.
- A service that ends after midnight was not offered: `commerce/booking-past-midnight.md`.

## What was opened as an issue?
- #19134: every booking named the organization address as its place: a service now has its own Place (`commerce/booking-service-place.md`).
- #19135: units of a stock location that was switched off stay for sale and the cart takes them off.
- #19136: a queue place open past midnight refuses numbers before it and loses the waiting at 00:00.
- #19137: a classic form's e-mail address per choice when the form is converted: fixed in #19876 (`designer/layout-form-choices.md`).

## What read clean?
- A pickup is offered only where the location holds the cart; units can be transferred out of a switched-off location; a placed pickup order still names it.
- A branch's own coordinates, the warning when its address is edited, the list's order and filters; the list page is in the site map, the branch entry page is not.
- The next day's day off, holiday, special hours and bookings bound a booking across midnight.

## What does the product not have?
- "Open now" and opening hours as data (they are text), LocalBusiness structured data made from a record (a page's own JSON-LD takes it), hours per branch for one member of staff, a chat per branch, a sales report by stock location, a till tied to a stock location.

Related: docs/memory/platform/place-list-cards.md, docs/memory/commerce/stock-locations-moves.md, docs/memory/commerce/walk-in-queue-rules.md
