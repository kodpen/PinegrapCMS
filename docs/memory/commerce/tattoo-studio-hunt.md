---
name: tattoo-studio-hunt
description: Bug hunt of a tattoo studio with four artists, from a customer's first question to the third sitting: drawing, deposit, sittings weeks apart, consent paper, counter, aftercare; fixed, clean, left
---

## What was followed?
- One story on made-up data: a question with pictures, a drawing approved in rounds, a deposit and three sittings (one with a guest artist of dated hours only), the consent paper, the counter in the evening, the weeks after.

## What was fixed (#22671)?
- A proof on a deposit's order kept asking for an answer, by mail and in My Account, after its booking was over or cancelled (`order-line-proofs-model.md`).
- A booking whose refunded deposit order was deleted read "Deposit paid" again (`booking-deposit-given-back.md`).
- A form saved for later before signing could be sent unsigned from its record page, with a required signature too (`ui/submitted-form-edit-signature.md`).

## What was walked on a sandbox and read clean?
- The consent form saved half-way and finished on the phone width; the guest artist's free days and times when a booking is moved; the reminder's and the manage link's values of each sitting; My bookings with a no-show.
- A counter sale of the rest and a care product with the ERP on, paid part in cash and part by card: total, tax, invoice paid, both tills.

## What was read in the code and is clean?
- Contact card and lead with bookings, deposit order cancelled or refunded, order again, retention and erasure of bookings and of signed forms, audiences' booking conditions.
- A drawing sent again after its approval: the newest version waits, the approved one stays in the list.
- Afterwards: a flow that waits one and seven days and mails, the survey after a visit, the affiliate commission of a deposit's order.

## What does a studio do where there is no feature?
- Sittings that belong together are separate bookings; the rest after a deposit is worked out by hand; a tip is a product.
- The share of an artist who rents a chair is an affiliate commission or a sheet of their own. The leave for a photo and "no minors" are questions of the form.
- A free touch-up is a service priced 0.

## What was left?
- An order refunded whole by its amount alone, without a note on the line, still has its proof waiting.
- Edit Booking still links to a deposit order that was deleted (`edit_booking.php` was held by #22572).
- A required field that the record page's layout does not draw is not asked at the finish; so is a required signature.
- Answers changed after the signature was given at "Save for Later" read "document changed": meant so.
- The launch journey's "Booking hours" step reads weekly hours; a site whose only staff has dated hours alone stays on "no hours".
- Not walked: a gift card spent on care products in the site's checkout, the evening's till statement. The two rounds of changes to a drawing were read, not walked.
