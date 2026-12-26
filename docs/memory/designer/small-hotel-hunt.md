---
name: small-hotel-hunt
description: Bug hunt of a small hotel's summer on the Hotel template (2026-12-25, #20432): rooms, booking requests, the desk, a meeting quote with several tax rates, gift cards; fixed, read clean, left
module: widgets_list_search
---

## Which parts of Pinegrap does a small hotel use in a season?
- The rooms and the booking requests of the Hotel template are records of two forms; a request is never a reservation (`design-template-hotel.md`). Money comes in with an order, a gift card or an invoice.

## Which story was walked?
- A sandbox in Portugal (euro, Europe/Lisbon, day first), English and Portuguese pages: a room added, a guest's request from a phone and a computer, the desk's answer, status and corrected day, a repeat guest who sets a password later, a firm's enquiry, its quote and invoice, a gift card spent in two orders.

## What was fixed?
- A list's search found no day typed as the page prints it (`form-list-search-record-columns.md`).
- An answer left blank kept its label on the record pages of eight templates (`widget-hide-if-empty.md`).
- "Ask with this plan" on a room's page opened the request without the room.
- Two adults and a child read as "2" in the desk's list and in My Bookings.
- The desk could not search its requests by the day of arrival or departure.
- A room added on New Room could not be chosen on the booking form, and nothing said so: the page tells the owner to add its name there.

## What read clean?
- `?room=`, `?plan=` and `?offer=` on the Portuguese page; dates over the new year and typed 30/12/2026; a past day refused; a double press makes one request.
- The request's e-mails in the page's language, the message thread, the desk's correction shown to the guest, a stranger with the link sent to sign in, a request sent signed out joining the account once its address is proven.
- A room set to Incomplete for its repairs: out of the lists and its page 404 in both languages, back as it was when completed.
- A quote of four lines at 23, 13, 23 and 6 %, accepted, invoiced and issued with the same figures, line by line.
- A card of 250.00 issued when the payment arrived, 246.00 used with the tax of the first order, the last 4.00 in the next.

## What was left?
- A departure before the arrival is taken: a form has no rule that compares two dates (Campsite and Car Rental ask two days as well).
- The room choices of the booking form and the table of Rates are fixed; they do not follow the Rooms collection.
- A message's e-mail is in the site's language, not the guest's: nothing keeps a sender's language (`core/reader-language.md`).
- The Forms list does not sort by an answer, the Summary has no card for the staff-only Status (`ui/form-summary-drawing.md`), a flow waits 90 days at most.
- "Valid for a year" on the gift card's page follows no setting: a card has no last day until Site Settings gives one.
- While a room is out for repairs the booking form still offers it. A voucher's page invites who was given it to review, the software takes a buyer's review only.
- Not walked: a fee paid with the request and given back, a card payment, the mail after the stay, next year's offer, pictures in a room; the VAT report and the gift card list were read with one invoice and one card.

Tests: `tests/small_hotel_hunt_test.php`, `tests/form_list_search_day_test.php`, `tests/designer_widget_fixes_test.php`.
