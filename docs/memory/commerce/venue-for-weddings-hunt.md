---
name: venue-for-weddings-hunt
description: The bug hunt of a hall hired for weddings (2026-12-24), from the viewing and the offer to the instalments, the guests' answers, a called-off date and the review: what it fixed, read clean and left
module: booking_deposits
---

## Which story was walked? (PR #19445)
- The Wedding template on a sandbox: a couple sends the enquiry and books a viewing; a "wedding day" service of 12 hours with a deposit is booked for a Saturday in June, moved once and called off; a second couple asks for the same day; an ERP quote is revised twice, signed on its link, invoiced and paid by a deposit and two instalments; guests' answers are read on the Summary tab.

## What did the hunt fix?
- The booking widget could not leave the current month: its calendar showed no arrows, so nothing later than this month was ever booked. vanilla-calendar-pro takes the first and last day that can be picked as the calendar's ends when `disableAllDates` stands with `enableDates`. `month()` in `pg_datetime.js` now gives `displayDisabledDates: true`; its ends are then `dateMin` and `dateMax`.
- A booking's deposit order had no contact: no invoice could be made for it and the customer card did not show it. `pg_booking_deposit_contact()`: the signed-in customer's own contact, else a new one from the booking, opted out, in the Orders contact group, as at the checkout.
- The manage page's cancel said nothing of a paid deposit. The question and the page after it say that it is not refunded automatically and to write to the shop.
- The manage page's free days had no weekday, so nobody could pick a Saturday: "Sat 26/12/2026", and the weekday in full on the booking's own date.
- Wedding template 2.2.6: the enquiry's "Space" read "Boşluk" (a gap) in Turkish, now `lang('Venue Space')`; three pages promised an answer within a day, the enquiry within two: two days everywhere.
- Pins: `tests/booking_calendar_months_test.php`, `tests/booking_deposit_test.php`, `tests/booking_manage_test.php`, `tests/design_template_wedding_enquiries_test.php`.

## What read clean?
- The enquiry, its account, its two e-mails and its own page; the day held for the second couple while the first one pays, and closed to them once it is asked for; a lapsed hold booked again.
- Payment Received confirms the booking; the customer's move keeps the deposit and gives a new link; a cancel frees the day.
- The quote changed twice shows its last figures on the same link, is signed there and becomes one invoice; instalments lower what is open; the account's balance counts the deposit.

## What was left?
- A deposit order cancelled or refunded leaves the booking confirmed, "Deposit paid" and its day taken: issue #19474, needs a decision.
- An open invoice does not say that the account holds a deposit tied to no invoice: issue #19475.
- A number box has no total on the Summary tab, so guests are not counted: issue #19476, needs a decision.
- The last screen, the receipt and the order of a deposit do not name the day: issue #19477.
- Not walked: a deposit paid by card, a part refund through a provider, a return invoice for the called-off wedding, an invitation page built in the designer (the guests' answers were put into a form's records), the review, booking e-mails read as sent.

Related: docs/memory/designer/design-template-wedding.md, docs/memory/designer/booking-widget.md, docs/memory/commerce/booking-deposits-hunt.md, docs/memory/erp/quote-revised-three-times-hunt.md
