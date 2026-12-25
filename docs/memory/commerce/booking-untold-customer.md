---
name: booking-untold-customer
description: A booking moved, cancelled or confirmed when no e-mail or text could be made of it: what the manage page and Edit Booking say, and how a made message is found
module: booking_messages
---

## What does the customer read after moving a booking?
- "Your booking has been moved. An e-mail with the new time is on its way." only when that e-mail was made, else "Your booking has been moved. Keep the address of this page: an earlier link no longer opens the booking." (`pg_booking_manage_moved_text()`, #20220, #20250). Before, the e-mail was promised always; a site set up by a design template has a profile for the confirmation alone, so none came.

## What do the staff read?
- Edit Booking, after a move with "Tell the customer" ticked, a cancel or a request confirmed: the warning "No e-mail or text message was sent to the customer. Please tell them yourself." when neither was made (`pg_booking_untold_text()`). Before, the save said nothing, and the learner of an ill instructor came all the same.
- Not said: a booking cancelled after its end (it tells nobody), a move with the tick off, a new booking made by staff (the customer is on the phone), the API.

## How is a made message found?
- `pg_booking_message_mailed()` and `pg_booking_message_made()` (`includes/fn/booking_messages.php`) look for the row itself: `email_campaigns` by action and booking, `sms_outbox` by its reference. So a profile switched off, a commercial profile the customer did not opt in to, a missing address and a switched-off text all count as not sent.
- Only a row made since the change counts, less five minutes: the row carries the database server's clock, the change the web server's.
- "Made" is not "delivered": a mail server that refuses later is not known here.

Test: `tests/driving_school_hunt_test.php`.

Related: docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-manage.md, docs/memory/ui/booking-settings-messages.md
