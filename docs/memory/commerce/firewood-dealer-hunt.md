---
name: firewood-dealer-hunt
description: Bug hunt of a firewood and pellet dealer over a winter (2027-01-01, #24240): pre-season price, pallets, own lorries, promised stock, deposit, a hotel on account; what was fixed, read clean, left
---

## What was walked?
- A German sandbox shop (euro, prices with tax, 7 and 19 %, ERP on), June 2027 to May 2028 on a moved clock: pellets by the pallet, firewood by the cubic metre, briquettes, a deposit as required product; quantity prices and a pre-season offer; town free, villages by the pallet, no delivery beyond; 40 pallets in stock and more promised; the mill's purchase order; a hotel with its own price on account.
- Through Express Order and the panel's own forms: 15 orders, payments, returns, refunds, return invoices, receipts. By functions: the purchase invoice, the invoices, the wave, the account.

## What was fixed?
- Nine wet bags of 66 credited as 0.1364 of a pallet, which the return form proposes: Goods lost rounded it to whole units (`erp/erp-profit-goods-lost.md`), and the order's profit took the same money off twice (`erp/erp-order-profit-returns.md`).
- The same credit on the hotel's account: View Order went on asking for a return invoice and offered the rest of the pallet (`order-return-on-account.md`).
- Profitability shared an order's net sales by prices with tax, so a deposit or goods at 7 % lost a part to goods at 19 % (`erp/erp-order-profit-profitability.md`).
- On a phone "The refunds are covered by return invoices" ran out of the order's documents card.

## What read clean?
- The offer's last minute: a cart sent at 00:01 is stopped with the new total. An order of July keeps price, tax rate and the product's name when all three changed, on its invoice of October and its return of December.
- Fares by the pallet with two kinds in one cart; an address outside is refused; a minimum of two pallets.
- Oversold pallets: the line keeps what it took, goods of a cancelled order, of the mill and of a return go to the oldest waiting order.
- Eight of twenty pallets sent; a paid July order cancelled after the price rose: the paid sum is owed back. Payment in two parts three weeks apart.
- One invoice for the hotel's two orders, 30 days; VAT report, aging, balances and Profit and loss agree. Reorder takes the price of the day and says so.

## What was left?
- A refund of €40.77 meets a credit of €40.78: four places of a quantity do not reach every cent.
- A deposit that is shipped goods has no day to wait for: beside a pallet on pre-order its address is offered to the packers at once (`product-preorder.md`). Five pallets with three here and a pre-order date say "on back order" to staff; the classic order page says nothing to the buyer.

## What does the product not have?
- Zones by postcode or distance (country and state only), a number of stops a day, a driver's route or list without a network, moving a day's deliveries at once with a message, a deposit for each piece, a repeat order every three weeks, a report of goods paid and not delivered, a contact group by who bought between two dates.

## What was not tried?
- Sent mails, a card payment, payment on delivery with its code, a commission, the counter sale, the designed checkout, a stored period lock.

Related: docs/memory/commerce/timber-yard-hunt.md, docs/memory/commerce/craft-brewery-hunt.md, docs/memory/commerce/garden-centre-spring-hunt.md
