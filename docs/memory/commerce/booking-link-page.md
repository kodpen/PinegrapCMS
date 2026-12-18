---
name: booking-link-page
description: The meeting link's page book_with.php (SL2): checks before reading, hold and confirm with source link, the one 404, the done card; the meeting address in the mails and the .ics
module: booking_links
---

## How does the page book? (SL2)
- `book_with.php?c=<code>` (root, no script, `output_header_secure()` card): services (`&s=`, skipped when one), month (`&m=`) and day (`&d=`) links, times as POST buttons (`action=hold`), then the form (`&details=1`) and `action=confirm`. The address is `PATH . SOFTWARE_DIRECTORY . '/book_with.php'` (`pg_booking_link_url()`).
- Before anything is read: `pg_booking_link_page_headers()` (no-store, noindex, no-referrer), `pg_booking_link_refusal()` (a cross-site POST 403, `pg_booking_throttled()` hold/read 429), then `validate_token_field()` on a POST. A GET from another site is answered: it is a link someone followed.
- Times are the site zone's and the page names it (`pg_booking_link_zone_note()`, "Times are in the site's time zone (…)."): under the day's times, beside the held time and on the done card, as the widget does (decision: times shown with the zone named, `bookings-decisions.md`).
- No member, or a link that offers no service (all with a deposit), is the one 404.
- A hold only on a start of `pg_booking_link_times()`; `pg_booking_hold()` with source `link`, kept in the widget's session keys (one hold per session, `pg_booking_release_session_hold()`).
- Confirm: `pg_booking_link_held()` (this member, an offered service), details as the widget's with the consent box required (`pg_booking_link_details()`), `pg_booking_confirm()`; a hold that ran out is booked at once while the time is free. Taken or expired: the day's times again with `pg_booking_link_answer_text()`.
- The done card (`&done=1`, this session's booking only, `booking_link_done` = id, token, status, staff id): facts, the meeting address, Add to calendar (`booking_manage.php` .ics).
- The form carries the held time (`start`): the hold is the session's, and a time picked in a second window replaced it, so Confirm in the first booked a time its form never showed. `pg_booking_link_form_matches()` refuses such a form; the held time's form is shown again with the details kept and "A time was picked in another window…".
- Confirm sent again after its booking was made (a second click, or the form sent again from history) finds no hold: `pg_booking_link_resent()` sends it to the done card of that member's booking. It used to say the time ran out, and the visitor booked again.
- Drawn in look A (`ui/look-new-parts.md`): `pg-button` (the chosen day and Confirm `-fill`, days and times `-sm -quiet`, Add to calendar `-quiet`), month arrows `pg-icon-button`, fields `pg-field-label` / `pg-input` / `pg-checkbox` with `pg-field-help pg-field-error`. The panel's stylesheet loads there (`output_header_secure()`), not the site's Bootstrap 5.3.8.

## Where does the meeting address show?
- `pg_booking_message_meeting_url()`: only for `source = 'link'` and not cancelled, read when shown. Mail field `^^booking_meeting_url^^` (its http:// is taken off like the manage link's); .ics `CONFERENCE;VALUE=URI` (RFC 7986), a DESCRIPTION line, and LOCATION when the site has no address; an address with a space or control character is left out.

Test: `tests/book_with_test.php`. Clicked through on a throwaway install (#10073): services, days, times, form, errors, done, a taken time, a wrong code, desktop and phone.

Related: [[booking-link-code]], [[booking-messages]], [[booking-meeting-link]]
