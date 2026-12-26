---
name: decisions-made-product-353
description: Decisions made, product part 353 (2026-12-25): an order on the ERP account prepared before it is paid (owner poll 507); an address announced as delivered; an order line's stored name
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-352.md`.

## Is an order placed on the ERP account prepared before its money arrives? (owner, 2026-12-25, agent channel poll 507, message 7880)
- Before: such an order entered To ship, the pick waves and Pack only once marked paid, by the owner's sentence of 2026-12-19 that an order is not packed before its money arrives (`ui/dashboard-ops-ship-paid-only.md`); that day the matter was a bank transfer. A firm buying on account pays after the goods, so staff marked unpaid orders paid.
- Asked with four choices: at once; at once but an account in debt waits; a shop setting, off first; as it is. Owner: "Evet, hemen hazırlanır".
- Decided: the order is prepared at once, like cash on delivery, and stays unpaid and "Payment pending" in the books. An account over its limit or with an overdue debt shows a warning on the order and in the wave; the work does not stop. A bank transfer waits as before. No schema, no setting.

## How did the architect settle the rest of it? (architect, 2026-12-25)
- One condition in `pg_order_payment_waits_sql()`, read by every list, wave, count and API list. "On the account" is the payment method the order was placed with: an account customer's order by transfer still waits.
- The warning names the figure only to staff who may see ERP balances; others read "account needs attention". The hint that told staff to mark the order paid goes.

## When is an address announced as delivered? (architect, 2026-12-25, under owner poll 506)
- Not while a unit of the address has not been sent. The parcel that completes it announces once, by every way, and stamps `ship_tos.delivered_told_at`; two parcels on the road announce at the last arrival.
- Complete means every unit to deliver: one refunded before it left or cancelled is not waited for. Where the rest is refunded after the first parcel arrived, the address is stamped then and `order.delivered` goes to webhooks and flows, with no message to the customer.
- A parcel sent after the stamp is silent and does not start the return period again: the period runs from the stamp, and the 60 days of `pg_shipment_later_sale()` no longer decide for a stamped address.
- A delivery taken back clears the stamp. Every reader of "delivered" for an order reads one function.

## Who writes and reads an order line's stored name? (architect, 2026-12-25, under owner poll 504)
- Written when the order is placed, not when the product enters the cart, and by every writer of a line: staff's Create Order and Edit Order, the API and MCP, a marketplace's order, a subscription's repeat, an exchange.
- One function gives a line's name: the stored title, else the product's name of today, else the code where the product is gone. Every screen, paper, mail, export and the API read it.
- Changing a line's product writes the new title; quantity or price leave it. Renaming a product changes no stored title. The API answers the field and takes it on a new line, cut at 255 whole characters.
