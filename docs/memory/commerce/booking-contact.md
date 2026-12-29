---
name: booking-contact
description: Settings › Bookings › Contact for bookings: whom a customer reaches once a booking can no longer be changed online; what page, mails and texts say then; start reminders 48 and 2
module: booking_contact
---

## Which contact is a customer given?
- `pg_booking_contact()` (`includes/fn/booking_contact.php`, loaded by `booking_messages.php`) gives name, phone, address and site; the page, the mails and the texts all ask it (#20196).
- Settings › Bookings › Contact for bookings holds a phone number and an e-mail address, both optional (`config_text` `booking_contact`). Without an address there: the reply address of the switched-on confirmation profile, then the site's address. The name is the organization's, else the site's title.
- A staff member's own address or number is never given.
- The number is kept as typed, in any country's form; `pg_phone_call_address()` makes the link. A box that holds no address or no number is refused, not dropped.

## What does the booking page say?
- Once neither a cancel nor a move is open (`pg_booking_change_closed()`): "This booking can no longer be changed online. To change or cancel it, get in touch with us.", then the name, the number that dials, the address that writes with the service and day as subject (month as a word: the shop's order may be the other one), and the site. Without number and address the name and the site stay.
- The same block follows the words about a paid deposit and stands on the card of a dead or ended link.
- Before, the page said "Please contact us" and gave no way to: with a 24-hour window that was every reminder's link, so a customer who could not come did not come.

## What do the mails and texts say?
- The built-in line "Change or cancel your booking: <link>" becomes "Your booking: <link>", the sentence above and the contact (`pg_booking_mail_body()`), in the language the line is stored in, in a profile of any booking action. Asked when the mail is written and again when a waiting one is sent. Any other text of a profile is left as it is, and so is a mail made from a page.
- A built-in text message adds "To change it: <number>", else the address: one way, as each character is paid for.
- A site's own texts can name it: `^^booking_contact^^` in a campaign profile, `^^contact^^` in an SMS text.
- The confirmation's link on the booking widget reads "View booking" instead of "Change or cancel your booking".

## Which reminders does a site start with?
- A new installation and a design template that brings the first services store 48 and 2 hours (`pg_booking_settings_start()`), never over stored rules; the cancellation window stays 24. A running site without stored rules goes on at 24 and 2.
- Under Reminders each one at or inside the cancellation window says "This reminder arrives when the customer can no longer change the booking online."

## Who is told when that address leaves?
- `pg_mail_recipients_left()` names Contact for bookings when an account with the same address is disabled or deleted.

Test: `tests/booking_contact_test.php`.

Related: docs/memory/commerce/booking-messages.md, docs/memory/commerce/booking-manage.md, docs/memory/ui/booking-settings.md
