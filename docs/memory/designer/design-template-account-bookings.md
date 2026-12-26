---
name: design-template-account-bookings
description: My Account of every shipped template with the booking widget lists the visitor's online bookings (section `bookings`), apart from the template's own requests; the test that asks it of a new template
---

## Where does a visitor of a template find a time booked online?
- In the template's designed My Account page: a heading and an element bound to the section `bookings`, both drawn only while `has_bookings` holds (`$show_when('has_bookings')`). It stands after the cards of the template's requests and before the subscriptions, the orders or the inbox card.
- Before (#20417) 25 templates placed the booking widget and had no such block, so My Account showed nothing of a time booked online. Bike Shop had it from the start, Veterinary from 1.4.10 (#20381).

## Why is the heading "My Booked Times"?
- The templates have lists of their own requests (records of a form) called My Bookings, My Appointments, My Visits, My Reservations. A time picked in the booking widget is a row of `bookings`, never in those lists. The heading must not be the title of one of the template's pages.
- "My Bookings" is no choice in a new template: its Turkish text says "my booking requests". Bike Shop says "Your bike fit appointments", Veterinary "My Bookings".

## What do the lists of requests say?
- Their empty text names requests ("No appointment requests yet."), never "No bookings yet": a visitor may have a time booked online. Salon, Clinic, Cafe, Gallery, Home Services and Brewery said so before.
- A help answer to "How do I change or cancel …?" that sends the visitor to a request's page is followed by "A time you booked online is under My Account; change or cancel it there."

## Does an installed design change?
- No: a template is read only when a site opens it ([[design-template-refresh-rules]]). A site that has the template adds the block itself: a My Account widget's section `bookings` in the editor ([[account-order-open-blocks]]).

## Which test asks it of a new template?
- `tests/design_template_account_bookings_test.php` reads every shipped template: with a `booking` widget and a My Account tree of its own, the section is there once, shown only by `has_bookings`, under one heading that is not a page's title. A My Account left to the palette's layout (`starter`) has the section already.

Related: docs/memory/designer/booking-templates.md, docs/memory/designer/design-template-booking.md
