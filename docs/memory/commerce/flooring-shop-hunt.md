---
name: flooring-shop-hunt
description: Bug hunt of a flooring shop (2026-12-25): laminate sold by the box and spoken of in square metres, 19 boxes with 12 in stock, a contractor's quote in m², a part return; fixed, read clean, left
module: order_ship_mark, order_opened_earlier, order_view
---

## What was walked?
- A Turkish sandbox shop (lira, 20% on top, own lorry by weight): boxes of 2.22 m² at 18 kg in two decors, skirting, underlay, a free sample with a limit of 2, 7% off from 10 boxes.
- 19 boxes with 12 in stock, paid by transfer; the rest bought with one purchase order and received in two parts; 3 boxes returned, refunded by hand, the return invoice; a second order of 60 boxes with 36 in stock, sent and noted in two parts.
- A quote of 240 m² changed twice (244.2 m² at 365.00 less 2.5%), signed on a phone, invoiced, paid by 50,000.50 and the rest.

## What was fixed?
- "Mark as shipped" wrote the whole line over a smaller shipped quantity typed beside it: `order-mark-shipped.md`.
- View Order's shipped quantity box had room for one digit (36 read as 6); its refusal pulled the stepper apart, and a line total of seven digits broke inside its number: `order-screen-shipment-card.md`.

## What read clean?
- The same figures (19 × 825.64, tax, shipping of 374 kg, total 24,717.49) on the cart, the receipt, View Order, Print Order, My Account, the ERP invoice and the API; the return's 2,972.30 on the card and on the return invoice; the quote's 113,644.88 on the editor, the customer's page, the invoice and the API.
- Goods that came in went to the waiting order first, 3 then 4, later 24; Pack and the second delivery note listed the rest alone; the stock value and Profit and loss counted 16 boxes after the return.
- In yen: 93,946 in whole units on the checkout, the receipt and the invoice; three boxes back suggest 11,297.
- Two people pressing "Mark as shipped" at once: one is stored, the other refused (`order-screen-opened-earlier.md`).
- The sample's limit of 2, "37,5" refused in the quantity box, Reorder, an account's agreed price in the quote editor.
- Ten panel screens and the customer's pages at 390 px: none is wider than the phone.

## What was left?
- #20741 a pack closed short and "Mark as shipped"; #20742 more pieces asked back than were sent; #20743 a line in m² moves a stock counted in boxes (a decision); #20744 Pack does not say what has not come in.
- Not there, so not faults: a price per m² beside the price (planned since: `product-content-unit-price.md`), a calculator from m² to boxes, an upper weight for a shipping method, photos on a return, a phone number on the delivery note, sales in m² in the reports.
- The Profit card keeps the cost of returned goods by rule (`erp/erp-order-profit-record.md`), so it says less than Profit and loss after a return.

## What was not walked?
- A designed product page and cart, a carrier's live rate and containers, a card payment, e-mails as delivered (the sandbox has no mail server).

Related: docs/memory/commerce/order-sent-in-parts.md, docs/memory/commerce/sale-by-weight-hunt.md, docs/memory/erp/erp-goods-bought-in-parts-hunt.md
