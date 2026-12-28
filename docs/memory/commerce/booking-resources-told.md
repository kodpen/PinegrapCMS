---
name: booking-resources-told
description: Where a booking's room or device is named: to the customer (mail, text, manage page, My bookings, calendar file) only with "Name it to the customer" on, to the staff in the Workspace always
module: booking_resources, booking_messages, booking_mail_profiles, booking_manage
---

## Where does the customer read the room or device?
- The built-in confirmation, reminder and moved e-mail: a line "Room or device: Room 1", in the five shipped languages, gone when there is none; the manage page and the done card of a meeting link; the details line of My bookings; the .ics description. Several stand after each other: "Room 1, Laser".
- Only those with "Name it to the customer" on (`pg_booking_resources_told()`). One that is off is not hinted at: the texts are those of a booking without any.
- A cancelled booking names none to the customer, as it has none any more.
- The built-in text messages: beside the service, "Haircut (Room 2)", with the person "Haircut (Ann Lee, Room 2)" ([[booking-message-names-person]]); cut at 40 characters, as each is paid for.
- Texts the site wrote: `^^booking_resource^^` in an e-mail, `^^resource^^` in a text message (whole, not cut), listed with the other fields; a text without the field is not touched.

## Where do the staff read it?
- Every name, also one kept from customers: the card and the # list of a booking tag, the assistant's reading of bookings (`resources` in `ws_ai_agenda_rows()`), the field "Room or device" of a flow's booking record. The rights are the agenda's, as before.
- On the agenda, New booking and Edit Booking: `ui/booking-agenda-rooms.md`.
- Not yet: the API, webhooks, the assistant's own booking tools (step BR6 of `plans/booking-resources.md`). The bell line and the staff member's calendar do not name it.

## Which name, when the room changed after the booking?
- The booking keeps the room (`booking_resource_uses`); its name and its switch are those of the moment of reading, also for one switched off since. The table holds no name of its own.
- A waiting e-mail is written again at the send, so it reads the room of then; a text message says what it was queued with. A calendar file already added changes with the next one the customer gets.

## What does it cost?
- `pg_booking_row_took_sql()` puts `took_resources` into the booking's own query, `pg_booking_rows_took()` asks once for all rows that took something. A booking without any: the queries of before (1 and 1, sandbox); one with: one more; My bookings with 50 rows: one more, not one a row (confirmed 1, 2026-12-26).

## What of a profile made before the line existed?
- `pg_booking_mail_words_read()` knows the built-in text without the line too, and sends it as the built-in one of today. So a site that takes only this line out of its built-in e-mail still names the room: "Name it to the customer" is the switch for that.

## Are the names translated?
- No: they go out as written, like a staff member's name. The label is.

Test: `tests/booking_resources_told_test.php`.

Related: docs/memory/commerce/booking-resources-model.md, docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-mail-profiles.md, docs/memory/commerce/booking-manage.md, docs/memory/workspace/workspace-booking-record.md
