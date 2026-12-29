---
name: paint-shop-hunt
description: Bug hunt of a paint shop that mixes colours (2026-12-29): a make for an order, a wrong tin, withdrawal, goods not sent abroad, painters on account, price per litre, a recall
---

## Which story is walked?
- A paint shop that mixes colours, as the shop, its customer and its accountant: a base and a tint mixed for an order, a wrong tin made again, a withdrawal, goods that are not sent abroad, a painter's monthly account, a price per litre, a weekend offer, the count at the year's end and a batch called back.

## What was fixed? (PR #23369)
- A make did not say which size went in or came out ([[erp-make-screens]]).
- The withdrawal page, its receipt and the return request offered two sizes under one name ([[order-line-sizes-apart]]).
- So did "Return an Invoice", the card refund window and the arrivals of a purchase order ([[erp-line-product-code]]).

## What read clean?
- The sale: sizes as variants, the unit price on page and cart, a colour code asked for each tin, the same colour ordered again from My Account, and the notice when the price has changed since.
- Makes: their costs, the shares between the sizes, a wrong tin made again. The wrong tin turned into a bargain product by a make carries its whole cost there, so the profit report shows the loss on the bargain.
- Withdrawal: paint is refused with its reason, before the purchase too; the brushes are taken back, the goods go into stock, the refund leaves shipping out and says so, the gift card's part comes back only as store credit or by hand, and the return invoice opens after it.
- Thinner in one cart with paint, pickup at the shop, shipping by weight.
- A painter's agreed prices, his limit at the till, the monthly invoice, a payment on account and its statement.
- A price raised while a cart is open: the cart says it, and the order is placed at the price shown last. The till at 390 px.

## What was met and left?
- A shelf label has no field for the price per litre: #23392.
- Settled before: the cheapest of the whole cart is free in a two-for-one (#20409); a make comes from the default location; stock is counted in whole pieces; the counter does not fill in a product form and says so; no batch number on a product.
- The till has no field for a purchase order number.

## What was not walked?
- A quote kept open over a price change, a year-end closing of the oldest invoice and a recall by e-mail: other hunts walked them (`quote-revised-three-times-hunt.md`, `workwear-firms-hunt.md`, `product-recall-hunt.md`).
- A card refund sent to a provider: its window was opened with a made-up payment, nothing was pressed.
