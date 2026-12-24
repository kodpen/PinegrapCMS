---
name: software-licences-year-hunt
description: Bug hunt (2026-12-24) of a software maker who sells licences and downloads for a year: an ended licence on the receipt, doubled messages, My Account's Purchased Access; what read clean, what is left
module: order_access_account
---

## What was the area?
- One program in three editions (single, five seats, a year of access) on one private folder: checkout, receipt page and e-mail, order page, My Account, buying twice, twenty licences, a licence that ended and was bought again, cancel, a code, version 2, reviews, the order, product and report screens. Offline payment, Turkish, 390 and 1,440 px.

## What did it fix?
- An ended licence: the receipt and My Account's order still said "Download now" while the link was refused. Now the last day (`order-access-after-sale.md`).
- Two editions with the same receipt message printed it twice, on the page and in the mail.
- The starter site's My Account did not show Purchased Access: its own layout did not use the variable.

## What read clean?
- Bought twice and one order cancelled: the file stays, the cancel mail goes out, the cancelled order offers no download.
- An order of downloads only: no address, parcel or shipping on the order, its print and the To ship count.
- A file replaced under its name reaches earlier buyers at once (`private, no-cache`).
- An unpaid bank transfer cannot review, a paid one can. A code's discount is the same on the receipt and the order. Performance on Edit Product agrees with the orders.
- Buyers land in the product's contact group, which an offer can ask for and a campaign can write to.

## What is left?
- #19430: "Where used" does not list a file that a product's receipt message links to.
- The note under a billing address whose district is not listed says "before shipping", also when nothing ships.
- Known limits: no list of licence keys per product; the days of a line are multiplied by its quantity, so twenty yearly licences are twenty years for one account.
- Not tried: a card or a payment service, so a renewal that fails or is ended.

Related: docs/memory/commerce/bought-not-shipped-hunt.md, docs/memory/commerce/order-access-after-sale.md
