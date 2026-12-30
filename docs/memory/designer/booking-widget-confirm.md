---
name: booking-widget-confirm
description: Booking widget details step and confirm (#6596): form fields by name, signed-in prefill, auto_confirm status, expired hold rebooked when free, taken path, privacy page link
module: widgets_booking
---

## How is a booking made?
- The `booking_form` part is a plain `<form>`; its fields are found by `name`: `name`, `email` (needed), `phone`, `notes`, `consent` (sent only when the page has the box, then it must be ticked). `pg_booking_widget_details_clean()` checks them on the server and cuts them to their columns.
- The hold answer carries `visitor` (name, e-mail, phone of a signed-in account, `pg_booking_widget_visitor()`); the script fills only empty boxes. The page stays the same for everyone, so the page cache may serve it.
- `confirm` (counted with holds) uses the session's hold id and slot (`booking_hold`, `booking_hold_slot`): `pg_booking_confirm()` with status `confirmed` when the policy's `auto_confirm` is on, else `requested`; a signed-in visitor's user id is linked. The closing words are the site's `done` text, else the widget's for a booking or a request (`pg_booking_widget_done_text()`).
- A confirmed booking's words say the details were e-mailed only when a mail goes out now, not one that waits (`pg_booking_widget_mailed()`): every caller (widget, meeting link, deposit page) asks for the booking's own campaign, so a contact a commercial profile may not write to does not read it; only the canvas sample gives no id and asks for an enabled, immediate, Transactional one. Otherwise they end at "Your appointment is booked." (#17785).
- A hold that ran out is booked anyway when the day still offers its time; otherwise `expired`, and a direct insert refused on the key is `taken`. Both send the visitor back to the day's times, read again. A service no longer offered to them: `service` ([[booking-services-offered]]), words only.
- The notes start with the page's `?about=` value (200 characters; `Widget.about()`, #20235): the page of a home, room or car sends its record's title (`__page_link`, param `about`), so staff read what the booking is for. The visitor may change it.

- Any other named field a design puts into the form (an animal's name, a number plate) goes with the details as `answers` (label and answer, `ownAnswers()` in `pg_booking.js`) and stands before the notes, a line each, "Animal's name: Rex" (`pg_booking_widget_answer_lines()`, 30 at most). Before (#20381) it was asked, even as a required field, and lost. A file is not uploaded: its line says "(the file was not sent)".

## Who gets the link that changes the booking?
- The visitor whose request made the booking, on the confirmation, with or without an e-mail (decided in `workflow/decisions-made-product-284.md`, #17785): the answer carries `manage` (`url`, `label`; `pg_booking_widget_manage()`), and `pg_booking.js` (`close()`) draws it under the closing words and the day ([[booking-widget-says-once]]), "Change or cancel your booking"; in the last step when the design has no `booking_done` part.
- Once only: a confirmation sent again gets the booking's words without it, the page and the session never hold the token, and the answer is `private, no-store`. A reload starts the widget anew.
- After a deposit it comes with the first `payment` answer (`booking_paid` is taken out of the session first). None for a hold, a cancelled booking or a deposit awaiting its refund.

## Where does the consent box link?
- To the page the design templates install as the privacy notice: `lang('privacy-policy')` or `privacy-policy` (`pg_booking_widget_privacy_url()`); without one the link's span is hidden by `has_privacy_page`, never a dead link.

## Why do the month and the day have their own request tickets?
- Read again together after "taken" or "expired", one shared ticket dropped the day's answer, so the taken time stayed on the list, and the month's answer cleared the message. Now `loadMonth(month, true)` leaves the status line to `pickDay(day, note)`, which says the note before the times (#6596).
