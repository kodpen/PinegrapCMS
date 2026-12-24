---
name: company-gifts-hunt
description: Bug hunt of a company's New Year gifts (2026-12-24): thirty recipients in one order, packed over days, one back, one broken, two cancelled, ordered again; what was fixed, clean, left
---

## What does a shop offer a company that sends gifts to many people?
- One order holds any number of recipients: each line of the cart names its "Ship to", and each recipient has an own address, arrival date, shipping method and shipping charge.
- The card's text is a custom field of the shipping address page or a field of the product's form; both stand on the packing slip (`gift-for-another-hunt.md`).
- A signed-in buyer's recipients are kept in the address book by their "Ship to" name, and Reorder brings each line back under that name (`order-history-reorder.md`).
- The buyer's PO Number is a field of the billing step and stays on the order.
- There is no file upload for a list of recipients: each is added in the cart.

## What was fixed? (#19388)
- Orders › Delivery problems: five parcels of one order read alike. The recipient stands under the order number and in the drawer (`delivery-problems-desk.md`).
- Pick waves: a wave's Addresses view was thirty rows of one order number, and the printed pick list thirty equal codes. The view names the recipient, the paper prints one code per order with its recipients (`pick-pack-waves.md`). The site API still gives no name.
- Orders › Pack: the select, the buttons after a scan and the opened address's heading name the recipient (`pg_pick_recipients()`); on a phone only the heading shows, not its description, so the name stands in the heading.

## What read clean?
- Totals on the cart, the receipt, its e-mail and the order screen; the PO number on all of them.
- The packing slip of one address: no price, the right name and card text.
- Reorder a year later: Express Order fills every address from the address book.
- A cart finished by a colleague through its link: billing details start empty, recipients stay (`cart-link-order-owner.md`).

## What was left?
- The classic order page's tracking link ignores the parcel's own carrier (#19431); shipping e-mails do not name the recipient (#19432).
- A gift given back before it was sent is still picked: `pg_pick_waiting_addresses()` does not read returns.

Related: docs/memory/commerce/order-several-addresses-hunt.md, docs/memory/commerce/company-buys-hunt.md
