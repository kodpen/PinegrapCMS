---
name: coworking-year-hunt
description: Bug hunt of a coworking space's year (2026-12-25): day pass, membership, meeting rooms, members' pages, an office on invoices; how a guest reaches the membership they paid for; fixed, clean, left
module: order_paid_mail, membership, membership_link, order_receipt_notes
---

## Which story does the hunt walk?
- One house on the Coworking template: 40 open desks, 12 fixed desks, 6 offices, 3 meeting rooms and a phone box.
- A visitor books a tour, buys a day pass or a membership; a firm of five rents an office by contract and pays by invoice; rooms are booked, moved, called off and paid; the owner reads the year's figures.

## What was fixed (PR #20581)?
- A guest who paid by bank transfer never learned their member number: the receipt went out while the membership waited, and the payment mail did not name it. The mail names the product, the number and where to open it.
- "Open your membership" on a site with a page of the Membership Entrance type sent a signed-in account on to My Account, so the number could not be typed.
- The members' page refused a signed-in buyer with "Your Member ID could not be found" and no way on; it links to the entrance, which brings the person back. A receipt on a site with no entrance page gave the number without a place.
- Coworking and Gym templates: the order e-mail said "Your membership is ready" for an event ticket, a gift card and an unpaid order. It says what happens next, for whoever bought a membership.

## What read clean?
- Tried: the tour, office and sign-up forms; the days of a day pass and of a monthly plan, counted from the payment; a guest's ticket; a room booked from New York; a taken hour refused; a booking moved and cancelled by its link; the link's refusal inside the cancel notice.
- Read in the notes of earlier hunts, not walked again: the office contract and its repeating invoices (`service-contract-year-hunt.md`), a paused subscription and a failed card (`subscriber-card-expires-hunt.md`), the ended member (`membership-one-year-hunt.md`), a holiday (`closed-for-a-holiday-hunt.md`), one address for two people (`family-shares-address-hunt.md`), a sale on account (`counter-sale-who-owes.md`).

## What was left?
- A template's sample rooms share one staff member, so a booking of one room takes the hour from every other: #20593, with the choices.
- What the product does not have: a counted card of ten days, room hours inside a membership, several desks bookable at the same hour, a list of members who have not come, one monthly invoice of several counter sales.

Related: docs/memory/designer/design-template-coworking.md, docs/memory/commerce/membership-by-member-number.md
