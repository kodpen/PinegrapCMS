---
name: booking-untold-customer
description: What the manage page and Edit Booking say went to the customer after a booking was moved, cancelled or confirmed, also when nothing did, and how a made message is found
module: booking_messages
---

## What does the customer read after moving a booking?
- "Your booking has been moved. An e-mail with the new time is on its way." only when that e-mail was made, else "Your booking has been moved. The link you have opens it as before." (`pg_booking_manage_moved_text()`, #20220, #20250). Before, the e-mail was promised always.
- After a cancel the same: the page names an e-mail only when one was made (`pg_booking_manage_cancelled_text()`, #20197).

## What do the staff read?
- Edit Booking, after a move with "Tell the customer" ticked, a cancel or a request confirmed: the notice names what was made, "An e-mail to the customer is on its way.", a text message, or both (`pg_booking_message_told_notice()`, #20197).
- Neither made: the warning "No e-mail or text message was sent to the customer. Please tell them yourself." with "Open the booking messages" for who may open Settings (`pg_booking_message_told_text()`, `pg_booking_messages_link()`). A live flow of the event: "A Workspace flow writes to the customer about this.", as what it sends is not known here.
- Not said: a booking cancelled after its end (it tells nobody), a move with the tick off, a new booking made by staff (the customer is on the phone), the API.

## How is a made message found?
- `pg_booking_message_mailed()` and `pg_booking_message_ways_made()` (`includes/fn/booking_messages.php`) look for the row itself: `email_campaigns` by action and booking, `sms_outbox` by its reference. So a profile switched off, a commercial profile the customer did not opt in to, a missing address and a switched-off text all count as not sent.
- Only a row made since the change counts, less five minutes: the row carries the database server's clock, the change the web server's.
- "Made" is not "delivered": a mail server that refuses later is not known here.

Test: `tests/driving_school_hunt_test.php`, `tests/booking_mail_profiles_test.php`.

Related: docs/memory/commerce/booking-mail-profiles.md, docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-manage.md, docs/memory/ui/booking-settings-messages.md
