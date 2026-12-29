---
name: diving-school-hunt
description: Hunt over a diving school's week (course, boat of twelve, gear, health form, wind day, counter, API): five faults mended, what read right, what is left (#23237)
---

## What was walked?
Sandbox with the ERP, screens at 1440 and 390 px, mails read from a file; December 2026.
- A four-day course with a deposit, the rest at the counter; joining on day two; stopping after day two with a part refund.
- A boat of twelve with two ticket kinds; the last places taken online and at the counter at the same moment, each side winning once.
- Gear as a bookable service without staff that takes a suit, a tank and a computer; as a repeating event too.
- A product form per diver with a file, a child of 13; privacy export and erasure.
- "Close this day" for the wind; moving, refunding, store credit.
- The site in German with EUR prices; the day at the counter; Duplicate for next month; API and MCP lists.

## What was mended?
- "Record the refund" of a return: an amount smaller than the returned goods issued a return invoice for all of them without a word; it warns now (`erp/erp-return-refund-hand-off.md`).
- The tickets mail counted every ticket and named only the kinds' own; it names each one it counts (`event-ticket-kinds-site.md`).
- "Choose a date" at the counter: "Not enough left" stood beside the places of the whole boat, not what is left of the kind (`counter-sale-event-date.md`).
- A required radio button or check box of a product form had no star in the cart, so the buyer learnt of it by a refusal; "(1 of 2)" stood in English in the order preview, and in the built-in cart (`get_shopping_cart_content()`) until #23370.
- "Close this day" was silent about a course that began a day earlier (`calendar-close-a-day.md`).

## What read right?
- Money: deposit, rest, part refund, store credit, return invoice, exchange, account discount, till report; the same order in the site's USD and the buyer's EUR.
- Places: never more than the boat holds, whoever is first; the loser reads why.
- Closing: one mail a buyer in the order's language; who has no address is listed to call; bookings of the day are counted.
- Suit late: a day out of use on it warns "Bookings already made in …", the booking names it and offers the other suit; a new booking takes a free one. The customer is not written to about a changed suit, and the screen says so.
- Health form: the mail has the file's name only; the export holds the child's answers and file; the erasure waits for an order not invoiced yet, then deletes answers and file.
- API and MCP: bookings with their devices, events that began before the window, reservations and orders say what the screens say; a taken slot is 409 `slot_taken`, a cancel or a move writes the same mail.

## What is no fault here?
- A tip is a donation: with a price it sells at the counter; without one it is refused there, with the reason, as its amount is entered on the site.
- No card of ten counted down, no gift voucher for a deposit, no booking for more than one person: features that do not exist.
- The counter does not fill a product form and says so.
- A sandbox needs `config.translation_prefixes` (`de=de`) before `/de/…` opens.

## What is left?
- "Edit the answers" in the panel shows no star on a required radio group; the answers there are already chosen.
- Not walked: the booking widget in German, a real card payment.
