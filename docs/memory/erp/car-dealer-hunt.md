---
name: car-dealer-hunt
description: Bug hunt of a car dealer's month (2026-12-25, #20434): stock, test drives, trade-in, finance, a deal with a part payment, a car bought in euro, a return; what was fixed, read clean, left
module: booking_messages
---

## Which story was walked?
- A dealer in Poland on the Car Dealership template from the installer (country Poland, English pages, Polish added by hand), the ERP on, zloty, euro as second currency; as buyers on a phone, two salespeople (role 3), the bookkeeper and the owner.

## What was fixed?
- A booking's manage page, mails and calendar file said "Place: Poland" on a site whose address nobody has typed: the installer writes the country alone. `pg_booking_place_text()` (`includes/fn/booking_messages.php`) asks `pg_organization_address_given()`, as the other mails do, and the row is left out. Test: `tests/booking_messages_test.php`.

## What read clean on a sandbox?
- 34 cars from a CSV with semicolons, Polish letters and prices as "28 900"; the address filters with their pages, the feed, the home's featured cars, the same under `/pl/`; a car added from a phone with four pictures.
- A test drive booked online, moved, marked No-show; another by the request form. A trade-in with a photograph: two salespeople save the status and answer at once, the second is told what they replaced, both messages stay.
- A finance request sent signed out under an address that has an account is not in that account until the address is proven (`core/submitter-email-access.md`).
- A quote changed twice, one line without tax, accepted, invoiced, paid by a deposit and two transfers: list, account, aging, letter, dashboard, tax report and Profit and loss agree. A purchase in euro at 4.30 paid at 4.22 gives 1,200.00 zloty of exchange difference.
- The car returned alone, the old car given back, the difference refunded: account 0, the car in stock at its cost, sold again with its own profit.

## How is an old car taken in part payment entered?
- A purchase invoice on the buyer's account (type Customer and supplier). To set it against the sale: a receipt and a payment of the same amount through a till kept for it, each closing its invoice. Then every screen says 0.

## What was left?
- Until that is done a person who is customer and supplier is reminded of the whole sale, and charged the late fee on it, while the firm owes them on a purchase: their balance may be 0. With the architect.
- The mileage "12.000" of an imported file is 12: a lone point is the decimal there (`designer/collection-number-as-typed.md`).
- Not walked: a leave of the salesperson, a reminder a year later, a review, a mailing to buyers of one make; the bank's file of the transfers.

Related: docs/memory/designer/design-template-dealership.md, docs/memory/erp/erp-money-on-account.md, docs/memory/commerce/booking-messages.md
