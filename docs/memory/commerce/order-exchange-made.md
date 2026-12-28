---
name: order-exchange-made
description: What an exchange order's lines cost (pg_return_exchange_order_price()): what was paid for the returned piece plus or less the variants' difference, its discount and its tax, to the cent
module: return_exchange_order
---

## What does a line of an exchange order cost?
- What the buyer paid for the returned piece, plus or less today's price difference of the two variants, never below 0. What was paid is asked of the refund's own function (`pg_return_refund_estimate()`), line by line with the lines before counted as given back, so an exchange at the same price costs exactly what the return is worth.
- The buyer's share of the first order's discount stays a discount of the new order; the line shows the price it was sold at.

## Which tax does it carry?
- Its own day's. Prices that hold their tax keep the gross amount, prices with the tax on top keep the net one. With a rate changed from 20% to 22% (100.00 less 10%) the first costs 108.00 as before, the second 109.80, so 1.80 is due.
- Only a line at the same net price and the same rate, tax on top, takes over the tax that was paid, to the cent; every other line is taxed anew on what it is charged. Carrying the old tax plus the difference's was a cent off with several lines.

## Why may an equal exchange follow the return invoice instead? (PR #22773)
- The return of an invoiced order is worth what its return invoice comes to, and that document shares the tax out its own way. Two of three chairs at 45.67 with 8.25% gave 98.88 back and cost 98.87; three of five at 281.59 left 0.01 "The customer still pays", so the new order stayed unpaid.
- `pg_return_exchange_order_even()`: when every line of the return is exchanged at an equal price, the new order costs what the return is worth. Its tax takes the difference, the discount where prices hold their tax. More than rounding apart, or a dearer or cheaper variant, is left as it is.

## How is the return set against it?
- `pg_return_exchange_order_settle($worth, $total)`: what the return pays, what is still due, what goes back.
- Both papers are full: the return invoice takes back the first goods with their tax, the new order's invoice states its full price with its tax. The return is a means of payment, never a discount. VAT 20%: 120.00 back, 132.00 sold, 12.00 due. 8.25% (40.00 less 10%, a variant 5.00 dearer): 38.97 back, 44.38 sold, 5.41 due.
- The Commissions list, Edit Commission and the API (`exchange_for_order_number`) name the first order.
