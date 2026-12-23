---
name: bought-not-shipped-hunt
description: Bug hunt (2026-12-23, PR #18612): a download, days of access and a membership bought from the product page to a year later; what was fixed, what read clean, what is left
module: order_access_account
---

## What was the area?
- One buyer of a product with Grant Private Access (sample eBook), of 30 days of access (sample exam) and of a membership year, alone and with a parcel: checkout, receipt, e-mail, second device, My Account, end, buying again, return, cancel. Turkish and 390 px, offline payment.
- "Key codes" are offer codes, not licence keys: `key-codes-hunt.md`; two carts at the last one: `two-buyers-same-moment-hunt.md`.

## What did it fix?
- Membership days that reached no account were told to nobody: the bell and View Order say so now.
- The checkout asks whoever has an account to sign in first, and names what the account already holds without an end.
- The receipt offered the download while it was not open, and after a cancel (`order-access-after-sale.md`).
- A page closed after bought days says the day they ended and links to the order; the page of an ended membership links to its order too. My Account lists the bought access with its last day.
- The text part of a mail lost the address of a button (`core/mail-page-addresses.md`).

## What read clean?
- No address is asked with nothing to ship; in a mixed cart it is asked for the parcel only.
- The receipt's download link: signed in, on a second device after the sign-in, a download that goes on where it broke off (206).
- 30 days bought again after the end run from today, before the end they are added; a membership year likewise.
- Cancel takes the access back. Returning the parcel of a mixed order offers only the parcel's price and leaves the download open; a download itself cannot be put in a return.

## What is left?
- #18620 a private file's refusal, #18621 the Account widget, #18622 a cart not paid opens with the receipt's message, #18623 a cancelled unpaid transfer reads "Paid".
- Not tried: a card or a payment service, a really large file, two products that each set a start page, a site's own saved My Account layout.

Related: docs/memory/commerce/product-access-grants-hunt.md, docs/memory/commerce/membership-one-year-hunt.md
