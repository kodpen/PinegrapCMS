---
name: small-electronics-maker-hunt
description: Bug hunt (2026-12-25) of a small maker of electronics with serial numbers, from the batch bought in parts to the firmware file, the unit replaced under guarantee and the order abroad
---

## Where does a serial number live today?
- Nowhere of its own: no table or column holds one. A shop keeps it in a product's custom field, in the answers of a form, in the notes of an account or an invoice, and finds it there.
- The search box of Submitted Forms reads every answer, so a registered number is found there. Orders has no search of an order's notes, and `POST /orders/{id}/shipment` no field for a number: features that are missing, not faults.

## What was fixed?
- The designed order page showed a buyer who browses in pounds a converted total alone, though the shop charges in euros. The total now names the charged amount beside it, as the checkout does (`pg_order_total_with_charged()`, `order_currency.php`).
- The order page's history said nothing of money that went back: a partly refunded order read as if nothing had happened. One "Refunded" step a refund, with its amount (`pg_sw_order_refund_steps()`).
- A second parcel added after the first shipping message told the buyer both numbers, but its link and carrier were the first parcel's. The e-mail, the event a flow starts from, the text and the WhatsApp message now link to the parcel just added (`shipment-mail-fields.md`).

## What read clean?
- Buying: an invoice in yuan at a typed rate, its stock and cost; a pro forma in dollars turned into an invoice; an account on 30 days.
- Selling: pre-order with stock beside it, one order in two parcels and its packing slip, a battery refused for a country, an unknown VAT number refused, a purchase order number on the invoice, customs code and origin, the price page in pounds.
- After the sale: the registration form, a return with its refund, its mail and its return invoice (stock back once), My Account's list and order pages.
- The last units: a lowered price, the page of a sold-out product (Add to Cart off, "Notify me"). A crossed-out price shows only under its rule (`product-compare-at-price.md`).
- The Site API: order, orders, returns, product, a note with the numbers, a shipment.

## What was left?
- Create Order cannot send a unit for free: decided, an order sent again (plan `order-exchanges`).
- An ERP invoice typed by hand carries no reverse-charge wording of its own; it goes in the notes.
- The estimated shipping date of a pre-order lies before its day: in hand in #20527.
- Not walked, left to the earlier hunts: a late batch's buyers written to, a faulty batch's buyers, spare parts for one version, the firmware file and those told of it, the manual in five languages, the forum, the support mailbox, the answered review.

Related: docs/memory/erp/repair-counter-to-warranty-hunt.md, docs/memory/commerce/product-recall-hunt.md
