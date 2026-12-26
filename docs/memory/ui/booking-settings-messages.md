---
name: booking-settings-messages
description: Settings › Bookings, the Messages row: value rows Mails and Text messages naming the four booking events, on or not, the Reminders warning, the button that makes the reminder e-mail
module: booking_settings
---

## What does the Messages row show?
- Card `pgset-booking-messages` in its folded row between Booking rules and Booking widget texts (#11133); in the registry with keywords (reminder, mail, SMS, campaign profile). It posts only its button; each setting keeps one place.
- One inner card of value rows (DX2b "Value rows"): "Mails" (Change opens `view_email_campaign_profiles.php`) and "Text messages" (Change opens `#settings/contact/pgset-sms-messages`).
- Each row names all four events, on or not (#20197): "Goes out when confirmed", "Goes out when moved and when cancelled: its e-mail is made with the first one" (a profile still to come), "A Workspace flow writes when moved", "Nothing goes out as a reminder". With Reminders empty no reminder goes, so it stands in the last line even with its mail or text on. The folded row's line: "2 of 4 mails · 1 of 4 texts".
- "Save and make the reminder e-mail" stands under the rows while Reminders holds hours and the site has no reminder profile; it saves the screen and makes it (`booking_reminder_mail`, `commerce/booking-mail-profiles.md`).
- A mail is in the first line only by a profile that is immediate and Transactional. Any other profile has its own line, "Booking Confirmed: 1 day later · opted-in contacts only", and a reminder whose delay is as long as its hours one more, with a warning sign: it arrives as the booking starts, or later (#20193, `core/campaign-profile-start-by-action.md`).
- The meta line warns "No reminder mail or text is switched on: Reminders send nothing." while Reminders holds hours and neither sends a reminder (K4 of the plan); else it says where each is set.

## How is Reminders drawn?
- In Booking rules, a text box with its unit "hours before" (`form-adorn`), help naming the bounds (three at most, 1-168) and Messages; it posts `booking_reminder_hours` as before (#11133).

## What is left out?
- A reminder sent without a campaign profile or an SMS event: with neither, Reminders send nothing.

## Where do the values come from?
- One `pg_booking_settings_messages($mail_profiles, $sms_events, $reminder_hours, $first, $flows)` (`includes/fn/booking_settings.php`, `test_booking_settings_messages`).
- Mails: the switched-on campaign profiles (action, delay, send time, purpose) with `action_item_id` 0 among `pg_booking_mail_actions()` (no profile, no mail: `commerce/booking-messages.md`). Texts: the switched-on events of `pg_sms_message_settings()`.

## Why the key "Goes out {var:1}"?
- The existing key "Sent {var:1}" reads as a count in Turkish ("Gönderildi: 3"), so the row's sentence has its own key. The Turkish lines open with the verb and a colon, as the event phrases start in lower case.

Related: docs/memory/ui/booking-settings-rows.md, docs/memory/ui/booking-settings.md, docs/memory/commerce/booking-messages.md
