---
name: rental-shop-hunt
description: Bug hunt of a shop that lends things out for days and takes them back (2026-12-23): which ways Pinegrap offers for it, what was fixed, what read clean, what was left
module: stock_notify, event_check_in, calendar_event_changed, bookings, booking_messages
---

## Which ways does a shop have to lend something for days?
- Nothing named rental, and no booking longer than a day. A weekend let is a repeating calendar event of several days with separate, limited places (pieces) sold as a product; a day's let is a booking service of 1,440 minutes, one staff row a piece; days at a day price are a product with a form that asks the dates, the quantity being the days.
- A date in a product's form is only an answer: it holds no piece, and the return day is not held against the pick-up day.
- With event tickets off a cancelled order frees no place (owner's decision, `event-tickets-waiting-list.md`): a shop that lends needs them on.

## What was fixed?
- The mail to those waiting for a freed place printed the `<time>` element in its subject and body, and took the clock of whoever freed the place: staff in Tokyo cancelling, a Friday 10:00 pick-up read Saturday 1:00. It carries the event page's own range, first and last day (`pg_stock_notify_event_when()`).
- The door's list of dates had the reader's clock too (`pg_check_in_event_date()`).
- "Your pick-up is tomorrow" went to a customer whose reservation was cancelled or refunded (`event-changed-after-sale-hunt.md`).
- A whole-day booking could not be made on the spring clock change and ended an hour early on the autumn one (`pg_booking_end_at()`, `bookings-model.md`).
- A whole day read "00:00 – 00:00" in the mail, the text message, on the manage page and in My bookings: its end names its day (`pg_booking_message_times()`).

## What read clean?
- Tried on a sandbox: a weekend let through the cart, checkout, receipt, View Order and the printed order with the same days; a customer's dates and time in a product form; the order's invoice, a deposit returned as 0.75 of its line and the account's balance after it.
- Read: rooms held by events of several days, the Workspace calendar and Today with a booking that ends at midnight, the change notice, reorder of a past let.

## What was left?
- Issues, their files being held: two recipients who reserve one date are checked alone (#19208), a refund by lines leaves the place taken (#19209), a product's Submit Form stores a date as printed text (#19210).
- Bookings, Edit Booking and the API's free times still work a whole day out as 24 hours, or print "00:00 – 00:00" (`edit_booking.php`, `view_bookings.php`, `includes/api/resources/bookings.php`, held); what is stored is right.
- A let that has begun can still be reserved until it ends, as any event. An invoice's line names the product, not the days.
- Not tried: a card refund, a text message, a repair or a sale of a used piece, a price rise in high season.
