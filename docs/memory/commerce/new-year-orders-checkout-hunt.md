---
name: new-year-orders-checkout-hunt
description: "Bug hunt (2027-01-01) of the new year's order fixes, bought at the checkout in a browser and given back on the screens: fixed, clean, left"
module: preorder, preorder_access, preorder_restore, translate
---

## What was walked?
- What the PRs of 1 January 2027 on orders (#24156, #24157, #24172, #24181, #24182, #24193, #24196) had only written into the database: bought in Chromium on the Online Store design as a guest and as a member, by card (a stand-in for Stripe inside the closed network) and by transfer, given back on the panel's screens, the days passed with `faketime`.

## What was fixed? (#24231)
- On a page or in a receipt in the site's second language a pre-order's day, the end of an access or a membership stood in the site's date order beside the order's own dates: "4/10/2027" and "7.3.2027" on one German page. Now `core/page-language-figures.md`.
- A set that sold out after the sale lost its day: the order page, My Account and the closed page said "Opens when it is released", the receipt e-mail had named the day; a day moved afterwards was not followed ([[product-bundle-file-day]]).
- Restore Order counted units given back before the cancel, and the set's contents of today, among those over the limit: "× 4" where 2 went over ([[preorder-limit-count]]).
- A file that had opened named the day of its product's next pre-order on the order page and View Order ([[preorder-not-shipped]]).
- A French order said "Sommaire: 1 × …" of what a set holds; now "Contenu".

## What read clean? (confirmed 1, 2027-01-01)
- An e-book, a course seat, a set of seats and a set with an e-book in one order: one day on the product page, cart, checkout, order page, e-mail, My Account, View Order and the printed order; the files open on the day, one mail, the days of two purchases add up.
- The last place bought by two people at once: one pays, the other's line is taken off in words. A set returned, one refunded by lines at the service, a cancel, a restore: sum, stock and places agree each time.
- An ended folder and membership, bought again before and after the end, by transfer and by card; page and file say the same. A subscriber who buys the same folder reads that it adds nothing.
- Returned as store credit, the credit spent with a card on an engraved pre-order with a proof, the order cancelled: 37.89 and 14.29 go back where they came from; the same with its proof approved first. The folder's days go with the return.
- Two contacts merged with a part-returned order: the office's number stays, the entrance mails nothing for the other one, the account opens by it. "Reorder" of a returned order takes all its lines at today's price.
- Thirty class orders in 50 seconds: stock right to the unit, one wave, the one short order named; packed, marked shipped; a cancel gives its shirts to the order that waits.
- My Account on Bookshop and Hello, 1440 and 390, dark: pause, change, another delivery address saved with its new amount, in German too.

## What reads like a fault and is none?
- A pickup's subscription offers no "Change address". An order of a guest does not join the account opened later (`guest-becomes-member-hunt.md`).
- A limit is cleared when its pre-order ends, so a second run starts without one.

## What was left?
- A pickup method moved to another place names the new place on old orders, also on those already fetched: known, needs a stored place (`stock-pickup-hunt.md`). The stock goes back to the place it was taken from.
- Not tried: MySQL, a real payment service, the closed page of other designs than Online Store.

Related: docs/memory/commerce/preorder-real-checkout-hunt.md, docs/memory/commerce/uniforms-ahead-and-by-class-hunt.md
