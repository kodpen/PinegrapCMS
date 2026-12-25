---
name: ski-resort-winter-hunt
description: Bug hunt of a ski resort's winter (2026-12-25, #20495): season passes, family day passes, ski hire, lessons, closed days, gift cards, the end sale; fixed, read clean, left
---

## What was walked?
- The Ski Resort template with its shop on, on a sandbox with its clock moved from December to May: as the visitor (guest, signed in, from another country, on a phone), the desk, the hire shop and the office.

## What was fixed?
- A new shop's first bank transfer orders had no Payment Received button on View Order until a transfer had been marked paid: the limit of "not known" orders is now the installation time on a new site (`erp/erp-transfer-cancel-limit.md`).
- The lesson request and the group enquiry asked "Reply by" and took a file, and the staff saw neither: the staff e-mail and the detail screen now name them.
- The template's receipt told every buyer that a gift card "has already gone": it now says the card goes on the chosen day, once the payment is in. Existing sites keep their own text.

## What read clean?
- Season passes: the early price with its reference price, its end on the last day, access only after payment, membership days, the end of the membership.
- After the end the contact leaves the membership contact group and stays in the group the product put it in: the daily job empties the membership group alone.
- Day passes with the family offer, hire values per item, a cart in pounds with the receipt in the same currency, tax by country.
- Gift card: paid by transfer, sent at noon on the chosen day, not before; its code never on the buyer's receipt.
- Storm notice: on the site at once in both languages, by campaign to the pass holders.
- Goggles sold out: button off, a forced add refused, "Notify me", one mail when back.
- The end sale: an offer on a product shows the old price and the lowest price of 30 days, in the cart, checkout and receipt; "Sales by offer" is a ready report.
- The conditions page at 390 px on a 400 kbit/s phone line: first text after 9 s, 22 requests, 650 KB.

## What was left?
- 15 forms of other templates ask something their staff never see: an open `bug` issue holds the list.
- Returns, a late or damaged return's deposit and the moving of bookings were held by other PRs and not walked.
- Not faults but missing: one change of the end date for all pass holders, a pass that ends on a fixed day, an accessories page in the template, a ready order report by product.

Related: docs/memory/commerce/memberships-hunt.md, docs/memory/commerce/order-report-by-offer.md
