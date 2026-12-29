---
name: chocolate-maker-left-hunt
description: Bug hunt (2026-12-29, #23256): two hundred orders before the holiday, a set sent in two parcels, a month's consignment count and a German buyer's mails and papers; what it fixed, read clean and left
---

## Which story does the hunt walk?
- What the chocolate maker's hunt named as not tried, on a sandbox with the shop's own code: 200 checkouts through the Storefront API, a set of four pieces sent in two parcels, boxes on a cafe's shelf counted after a month, and a buyer who reads German from the order to the return.

## What did it fix?
- The packing slip of a set's missing part listed the whole set again with a 0 before what had left; it lists that part alone, quantity "–" (pick-pack-slip.md).
- A cancel put back pieces of an unsent set that had left loose in an earlier parcel: two pralines and a bar too many in stock. The shelf count expected them too (pick-pack-parcels.md, order-cancel-stock.md).
- In a month-first shop a German mail read "Montag, Dezember 28, 2026", its contract 12.2.2027 above and 12/28/2026 below, the parcel lookup 12/28/2026. The date takes the order of the reader's language ([[visitor-long-date]]).

## How long does the week before the holiday take? (measured 2026-12-29, 200 orders)
- A checkout 1.3 s with four at a time; none refused, no number given twice, the stock exact.
- Orders 1.1 s, View Order 0.75, Pick waves 0.3, Pack 0.3, a wave of 200 addresses 0.46, its print 0.4, Make list 0.35, Orders to invoice 0.5, Invoices 1.2.
- Payment Received for 204 orders 21 s with their mails; two waves over all of them 0.4 s; Mark Shipped Selected 4 s, 403 mails; 200 invoices with mails 40 s, no gap in the numbers.

## What read clean?
- A make of 130 bars goes to the orders that wait longest; each buyer got one mail an event.
- The set in two parcels: both numbers in the mails, a return with a kept part, an exchange with money back, the refund and the stock of every part.
- Consignment: parts moved to a location closed to sale, a delivery note that moves no stock, a draft invoice from it cut to what was sold, the rest moved back, the invoice cancelled and written anew, a return. Stock and the account's balance were right at each step.
- German: receipt, payment, shipment, request, approval, refusal, refund, exchange, goods sent again, withdrawal; invoice, return invoice, delivery note, order summary. All in German, money as "54,13 $".

## What is known and stays?
- The invoice of an order paid before it reads open; one cent of rounding between a set's refund and its parts; a custom "Order Shipped" template or legal template is one text for all languages.
- A set itself cannot be moved between locations, its parts can.

## What was left?
- The packing slip and the printed order are in the language of whoever prints them, also in a parcel to a buyer who reads another one; the ERP delivery note follows the order. Changing the slip is a product decision, as the packer reads it too.
- A delivery note holds no postcode of its own: it stands behind the street.
- Not tried: a marketplace, a card payment, a carrier's label.

Tests: `tests/pack_parcels_test.php`, `tests/order_cancel_stock_test.php`, `tests/stock_count_held_test.php`, `tests/reader_language_date_test.php`.
