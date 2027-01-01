---
name: last-day-untried-hunt
description: Bug hunt of what the PRs of 31 December 2026 and 1 January 2027 said they had not opened, pressed or called: which roads were walked by browser, HTTP and mail, what was fixed, read clean and left
module: privacy_requests, privacy_people, order_member_on_file
---

## What was walked?
- The "Could not verify" lines of those PRs, as the person who meets them does: a sandbox with the Online Store design, Chromium, calls with an application's key, and the letters a stand-in for `sendmail` keeps.

## What was fixed? (#24166)
- "Finish the erasure" was refused at the first press when something had been ticked before the erasure broke off (`core/privacy-request-erase-and-send.md`).
- "Erase and send" called the person erased while records were left out (`core/former-address-followed.md`).
- `POST /orders` and its dry run said nothing of several memberships in one line; the dry run nothing of what nobody would be given ([[order-access-sale]]).
- View Order never named the member on file on a counter sale, which keeps no address ([[order-member-on-file]]).

## What read clean? (confirmed 1, 2027-01-01)
- A set with an e-book on pre-order, from the designed product page on: cart, checkout, order page, receipt, My Account, "Your pre-order is out", and the file on its day.
- The storefront cart and checkout over HTTP: `access_adds_up` on each line.
- My Account: skip then cancel, resume after the access ended, change then skip, a changed quantity over a told price; the mails after them. "Change all" to its finished list.
- As letters: cart left, review due, credit ending, access ending (the paused subscriber's link leads to the order), price and change of a subscription, shipped. The survey's pass: sent, answered, kept back where a flow had asked for a review.
- A personal data request: form, proof link, answer, the copy opened, an erasure with a former address, broken off and finished.
- An order for another person, tax boxes emptied: no number on View Order, the API, the webhook or the Paraşüt sheets; the automatic invoice waits.
- The cancel box of a counter sale that came with a merge: no membership or folder named, none taken.
- The Site API's leave routes: written, refused twice, shortened, somebody outside the team, deleted.
- A form whose step asks a staff field: the question under it is shown, required, refused empty (the form was drawn on one page, its steps were not paged through).
- The new sentences at 390 px in German, Spanish, French and Turkish on My Account, View Order and the subscription's screen.

## What reads like a fault and is none?
- A site whose language is not its country's shows "1/20/2027" beside "20.1.2027": the site's date order is a setting of its own.
- An order's "Pre-order, ships from" keeps the day it was sold with once its product is out ([[preorder-ship-dates]]).

## What was left?
- #24168: a pre-ordered e-book "ships from" a day. #24169: most shop designs show a subscriber no subscription in My Account.
- Not tried: the seventh start (a product is ordered), a held renewal's card, a renewal charged after a change, an order whose every unit came back, an earlier revision of a submission, a renewal of another person's order, a form's fee, the Studio at 390 px, and "Apply none" with a paused or deleted flow or a colleague on leave (they need a model's stand-in).

Related: [[shop-new-year-untried-hunt]], [[untried-shop-work-hunt]], [[shop-walks-left-untried-hunt]]
