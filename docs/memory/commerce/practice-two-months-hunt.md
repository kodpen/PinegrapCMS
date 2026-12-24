---
name: practice-two-months-hunt
description: Bug hunt of a small physiotherapy and dental practice's two months (2026-12-24): intake form, one address for a family, reminders, an ill practitioner, recall, a patient's data; fixed, clean, left
---

## What was followed?
- One story on the Clinic template on a sandbox, a site in Turkish with the zone Europe/Berlin on a server in UTC: the appointment form and the booking widget on a phone, a parent who books for two children with one e-mail address, a patient who has none, reminders after a move or a cancel, a patient's data and its deletion.

## What was fixed (PR #20054)?
- The appointment form sent for a second child renamed the first child's contact and both submissions pointed at it. In `custom_form.php` a first name told apart from the signed-in person's contact now makes a contact of its own (`pg_cf_first_name_is_someone_else()`), as another e-mail address does; not on a form without an e-mail field or one that grants a membership.
- A reminder that still waited went out for a booking cancelled, moved or begun (`booking-messages-taken-back.md`).
- A booking made by phone without an e-mail address: no "Customer card", missing from the personal data export and erasure, not counted by the passive contacts rule (`booking-without-email.md`).
- After an erasure the automatic e-mails kept the person's name and booked service in their text (`core/personal-data-erasure.md`).

## What read clean?
- The widget at 390 px, two bookings in one session, each child's name on the agenda and in their e-mail; times in the site's zone; a reminder per child; one booked closer than a reminder's hours gets only the nearer one.
- An erasure cancels the coming bookings, and the agenda opens after it.

## What does the product not have?
- A room or a device two staff members share; a visit made longer than its service; a course of visits paid at once and counted down.
- A list or a contact group rule of who came for a service and has nothing booked since. Edit Contact lists no bookings.
- A form's answers tied to a booking: they meet only in the contact.
- The built-in booking texts and the template's subject do not name the person: two children's messages differ by the time alone. The field `^^name^^` / `^^booking_name^^` can be added.

## What was not walked?
- A form with a file and a signature handed on to the widget, a sent e-mail or text, WhatsApp, the invoice (`buyer-pays-no-tax-hunt.md` and the open tax work cover it).

Tests: `tests/practice_two_months_test.php`.
