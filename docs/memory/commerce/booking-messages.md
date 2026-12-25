---
name: booking-messages
description: Booking mails, SMS, .ics and reminders: booking.* events, four campaign profile actions (11.0.161), the .ics attachment, SMS kind booking, reminders by the general job without a column
module: booking_messages
---

## Who calls what when a booking changes?
- Every path that writes a booking calls `pg_booking_changed($id, $event)` once after the write (`includes/fn/booking_messages.php`): `created`, `confirmed`, `rescheduled`, `cancelled`, `completed` (no mail). It announces `booking.<event>` (`pg_booking_event_payload()`, no token), then mails and texts the customer.
- `pg_booking_confirm()` calls `pg_booking_created()`: `booking.created`, plus `booking.confirmed` and its mail when confirmed at once. A hold: nothing.
- `edit_booking.php` calls it when `pg_booking_status_event()` names an event; so do the manage page and the API.

## Which mails go out?
- Campaign profile actions `booking_confirmed`, `booking_reminder`, `booking_rescheduled`, `booking_cancelled` (#5032 question 3; step `upgrade_2026_11_0_booking_campaigns()`, 11.0.161, widens `email_campaign_profiles.action` and `email_campaigns.action`). Offered on the profile form once `pg_booking_ready()`, without commerce access; `action_item_id` 0. No profile, no mail; templates bring one: [[design-template-booking-mail]].
- `create_auto_email_campaigns()` takes `campaign_item_id`: profiles are matched on item 0, the campaign row keeps the booking id. `pg_email_campaign_mail_properties()` then attaches `pg_booking_ics_attachment()`. A contact with the booking's e-mail is passed so a commercial profile respects opt-out.
- Fields (`pg_booking_mail_field_meanings()`, listed under the action on the form): `^^booking_service^^`, `_staff`, `_date` (site date format), `_time` (start – end, site clock; a whole day's end dated), `_zone` (named), `_start` (takes `%%format%%`), `_place` (organization address, not a bare country), `_name`, `_reference`, `_manage_url` (`booking_manage.php?b=<id>&t=<token>`, [[booking-manage]]).

## Whose name is `staff_name`?
- `pg_booking_staff_public_name()` (pure): the contact's name only, `''` without one, never the login name (#7752: the manage page, mails and .ics showed it). Empty is left out.

## What is in the .ics?
- `pg_booking_ics()` (pure): METHOD:PUBLISH, one VEVENT, UID ([[booking-calendar-uid]]), UTC times, SEQUENCE `updated_at - created_at`, STATUS CONFIRMED / TENTATIVE / CANCELLED. RFC 5545 escaping, CRLF, folded at 75 octets.

## Which SMS go out?
- Events `booking_confirmed`, `booking_reminder`, `booking_rescheduled`, `booking_cancelled` in `pg_sms_message_events()`, kind `booking` (not commercial) in `pg_sms_kinds()`, off until switched on, on the SMS card once the tables exist (`pg_sms_message_event_shown(…, $booking_on)`). To `bookings.phone`; fields store, name, service, date, time, manage_url.
- Reference `booking:<id>:<event>:<start_at>`: a moved booking is told again, a repeat is not. A reminder's names its hours (`reminder-2h`): `sms_outbox.reference` is unique, so the 2 h text under the 24 h one's was not queued (#10399). A move's adds `:<updated_at>`: one moved back to an earlier start got no text.

## How do reminders go once without a column?
- No `bookings.reminded` column (#5032). The general job runs `pg_booking_reminders_run(time())` before the mail and SMS passes. It keeps its last pass time in `config_text` `booking_reminders_at` (claimed before sending, `platform/job-pass-time-claim.md`: a dying pass loses, not doubles; it looks back 15 min first, at most a day after a stop).
- `pg_booking_reminder_due()` (pure): a reminder's moment is start − hours (`pg_booking_policy()['reminder_hours']`, else 24 and 2); due when the moment fell in (last, now], the booking is confirmed, not started, and `updated_at` ≤ the moment (booked or changed after it: no reminder). Only the nearest passed moment counts: after a stop an old 24 h reminder never goes beside the 2 h one.

Test: `booking_messages_test.php`.

Related: docs/memory/commerce/bookings-model.md, docs/memory/platform/sms-order-messages.md
