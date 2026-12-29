---
name: clothing-shop-exchanges-hunt
description: Bug hunt of a clothing shop's exchanges (2026-12-24): returns in several parcels that add up to the cent, names on a translated page, how long an exchange takes today, what was left
module: returns
---

## How does a shop exchange a piece today?
- The buyer chooses the wanted size or colour on the return form (`order-return-exchange-wish.md`); the goods come back as a return and staff make the exchange order on its screen (`order-exchange-press.md`). "The size or fit is wrong" is a reason.
- The shortest way is the refund as store credit: the credit pays the new piece at the checkout by itself. The buyer orders again and pays the shipping again; the dearer piece's difference is paid there, the cheaper one's stays as credit.
- The shop cannot place an order that is shipped for a buyer (Create Order and `POST /orders` are counter sales), and nothing holds the wanted size until the goods are back.
- At the counter: Record a Return (received at once), the money from the till, then a new sale.
- The Order Report counts the old and the new order as charged, two sales for one kept piece (on purpose: `one-sale-same-figures-hunt.md`).

## What was fixed? (PR #20201)
- Pieces of a discounted order returned one by one gave back a cent or two more or less than the goods cost (three at 29.99, 10% off, 8.25% tax: 87.63 of 87.65). The rest kept the order open, so its affiliate commission stayed payable (`order-returns-full-commission.md`).
- `pg_return_refund_estimate()` now gives what everything back so far comes to with these pieces, less the same without them; everything back is what the order charged. With the ERP on and no invoice: `erp_order_refund_rest()`.
- The order screen's refund by lines (ERP on, no invoice) offered a piece again that a return had already paid back: `erp_order_refund_lines()` counts those returns. One marked refunded with 0 is not counted, as the order screen noted that money itself.
- On a translated page the returned piece stood in the shop's language beside its translated name in the order: `pg_return_present()` and `pg_return_customer_view()` translate it before "× 1" is added.

## What read clean?
- On a sandbox in euro (19%) and in dollars (8.25%), through the site, the panel and the mails: one of three kept, store credit spent on the other size and that order returned too (credit and payment part split right), an offer and free shipping lost by the return (the discount stays spread over what is kept), points, the ERP invoice and its return invoice, a counter sale with a till, worn goods and goods into another location.
- The approval is refused while the shop has no address to name.

## What was left?
- #20210: a return closed because its parcel never came cannot be received later.
- Prices with the tax inside do not exist yet (`plans/shop-prices-with-tax.md`): the euro shop added its tax.
- Not tried: a card's own refund, marketplace orders, the webhook bodies. An order shipped in part ran clean later: `shop-walks-left-untried-hunt.md`.

Tests: `tests/returns_in_parts_test.php`.

Related: docs/memory/commerce/order-returns-refund.md, docs/memory/commerce/counter-sale-returns.md
