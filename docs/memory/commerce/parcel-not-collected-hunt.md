---
name: parcel-not-collected-hunt
description: Bug hunt (2026-12-25) of a parcel nobody collected: sent again, refunded or left; which parcel a date, an e-mail and a label speak of beside a returned one; what read clean, what was left
module: shipment_returned
---

## What was walked?
- A shoe shop's orders on a sandbox: carrier states over the webhook in and out of order and twice, a second parcel typed by staff, a return without the first shipping price, paid on delivery, two parcels of which one came back, two recipients, a marketplace order, one abroad.

## Which parcel is spoken of beside one that came back? (`includes/fn/shipment_returned.php`)
- `pg_shipment_without_returned()`: a date typed for the address, the shipping and delivery e-mails, texts and events leave out a returned parcel while another is there. With only returned ones a typed delivery date still marks them: staff know better than the carrier.
- `pg_shipment_made_good()` (SQL twin beside it): a returned parcel no longer keeps its address from Delivered once one sent after it came back has arrived. One that travelled beside it does not count: half the order is still at the shop, the pill stays Shipped.
- `pg_shipment_estimate_passed()`: the checkout's estimate is not named for a second parcel that left after that day. A new Delivery Date on View Order is.

## What was fixed?
- The second parcel's delivery date turned the returned one into Delivered, so its return vanished from View Order and the Carrier scorecard. A marketplace's delivered answer did the same.
- The e-mail and text of the second parcel named both numbers and linked to the one that went back.
- Create Label refused the address for good: "already has a label", with cancelling one that had travelled as the way out. A returned parcel's label no longer counts and is not printed again by Print Labels.
- Paid on delivery, two addresses: the label sent again collects when the one that came back was the order's first.
- "Mark as shipped" was offered for the number that came back, with an e-mail to the buyer.
- Approving the return told the buyer to send the goods; the mail and the order page now say there is nothing to send, and the approval form asks for no carrier.
- A waiting review request went out for goods never received. It lets go of the order when everything is back (`pg_shipment_returned_reported()`); the next shipment asks anew.
- A label whose first report was "returned" took that day as the day it left.

## What read clean?
- Late, repeated and contradicting webhook messages after "returned"; Track Your Shipment; the filters Shipped and To ship; the query of the Orders search by tracking number, first and second one.
- The refund box leaves shipping out and names the full rest; the stock comes back once, when the goods are marked received; cancelling asks about the stock.
- A returned problem stays open on Delivery problems until a person closes it, whatever its age.

## What was left?
- Record a Return shows "Delivered (estimated)" for a parcel that never arrived.
- The classic order page prints the parcel's number without its state.
- Not tried: a real carrier or payment service, a designed site's order page, an order with an offer, points or commission (with a gift card: `shop-walks-left-untried-hunt.md`), the ERP and the month's reports but the Carrier scorecard (`shop-paid-at-the-door-hunt.md` walked the ERP).
- Sending again as an order of its own: `order-follow.md` ("Send again" on View Order).

Test: `tests/parcel_not_collected_test.php`.

Related: docs/memory/commerce/returned-parcel-no-estimate.md, docs/memory/commerce/shipment-write-path.md
