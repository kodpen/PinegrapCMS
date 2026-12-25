---
name: booking-link-lasts
description: A booking's link (booking_manage.php) is good for the booking's whole life, through every move; what its token is drawn from, when it changes, which older links go on working
module: bookings
---

## Which link opens a moved booking?
- Every link the customer ever got for it, the confirmation's included, until the booking's end as it stands now, whoever moved it: the customer, staff on Edit Booking, the Site API, an assistant or the Workspace (#20197, Direction point 1).
- Before, a move stored a new link's hash: on a site without a "Booking Moved" profile the customer held only the dead link of the confirmation and could no longer see, move or cancel the booking.

## What is the token drawn from?
- `bookings.manage_token` is a hash of the booking and its customer (`pg_booking_manage_stored()`: id, `created_at`, name, address, number, under the site's key). `pg_booking_manage_give($id)` writes it once the row holds who the customer is: at the confirm and when a paid deposit makes a hold a booking.
- The link's token is an HMAC of the id and that stored hash (`pg_booking_manage_token()`), drawn again for each message. No time and no staff member is part of it. No stored hash (an erased person, a hold) or no key: no link.
- A new path that moves a booking leaves `manage_token` alone; one that makes a booking calls `pg_booking_manage_give()`.

## Do the links of older mails work?
- Yes: their token is the one whose sha256 is stored, and `pg_booking_manage_token_valid()` takes it beside the drawn one. A booking moved before this change keeps the newer link; the one before that cannot be brought back.

## When does the link change?
- When the booking goes to another customer on Edit Booking or through the API (`pg_booking_customer_replaced()`, in `pg_booking_agenda_status_write()`): it gets a link of its own, leaves the former customer's account, and their waiting messages are taken back.
- Not another customer: a kept e-mail address; the same person's name (`pg_booking_names_differ()`) with a new address or number; without an address before, a kept number.
- A person who changes the address of their account keeps the link: only `email` is written.
- A reset of the encryption key: `platform/encryption-key-reset-links.md`.

## What does a page opened before a move do?
- Its forms carry the start they showed (`at`). When the booking has another one by now, neither the cancel nor the move is done: "The booking was changed meanwhile. Please check it and try again."
- The card of a dead link says it may be incomplete or a newer e-mail carries the link; it no longer names a move.
- After a customer's own move that made no e-mail the page says "The link you have opens it as before." (`pg_booking_manage_moved_text()`).

Test: `tests/booking_link_lasts_test.php`.

Related: docs/memory/commerce/booking-manage.md, docs/memory/commerce/booking-move.md, docs/memory/commerce/booking-messages.md
