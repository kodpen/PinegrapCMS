---
name: booking-service-place
description: A booking names the place of its service: the optional Place of a service (booking_services.place, step 11.0.449), else the organization address; one function for mails, manage page and .ics (#19134)
module: booking_messages
---

## Which place does a booking name?
- `pg_booking_place($row)` (`includes/fn/booking_messages.php`): the "Place" of its service (`service_place` of `pg_booking_message_row()`), else the organization address (`pg_booking_organization_place()`; `''` with nothing but a country typed there). A service with spaces only counts as empty.
- `pg_booking_message_context()` asks it, so `^^booking_place^^` in the mails, "Place" on `booking_manage.php` and `LOCATION` in the .ics follow without a change of their own.

## Where is it typed?
- Settings › Bookings › a service's drawer, the box "Place": one line, 255 characters at most, plain text, optional. The line under it says that the organization address is used when it is empty.

## Where is it stored?
- `booking_services.place`, VARCHAR(255) NOT NULL DEFAULT '' (step 11.0.449). Until the step has run the box is not drawn, the save writes no place and the messages read the organization address (`pg_booking_place_ready()`).

## Is it kept on the booking?
- No. A booking names the place its service has now, so a corrected address reaches the bookings already made; a mail sent before keeps its words.
- One address a service: a service given at two branches is two services.

## What about a booking made through a meeting link?
- As before: its meeting address stands beside the place in the texts, and is the `LOCATION` only where there is no place ([[booking-manage-meeting-address]]).

## Who else gives it?
- `GET /bookings/services`, the answer of `POST /bookings/services/{id}/needs` and what an assistant reads of the services: `place`, `''` for none. No page a visitor books on shows it.

## What did it fix?
- #19134: a business with branches sent the customer of a second branch to the head office, in the mail, on the manage page and in the phone's calendar.

Test: `tests/booking_service_place_test.php`.

Related: [[booking-messages]], docs/memory/ui/booking-settings.md, docs/memory/platform/three-branches-hunt.md
