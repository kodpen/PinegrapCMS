---
name: shop-prs-trial-mysql8-orders
description: Trial on MySQL 8.0.46, part three (2026-12-26): Orders list, counts, To ship and Profitability over a million orders against plain SQL; what was mended, what was not tried
module: order_list, order_list_figures, order_list_late_counts
---

Parts one and two: `shop-prs-trial-mysql8.md`, `shop-prs-trial-mysql8-payments.md`.
The shop: 1,000,000 orders over six years, 1.7 M lines, 512 MB buffer pool.

## Did the Orders list and its counts stand on MySQL (#21267, #21370)?
- Yes, every figure equals a plain count. Six years: All 960,714, Awaiting payment 16,667, To ship 15,727, Shipped 8,389, Delivered 822,169. The year 2026: 157,717, 2,736, 9,475, 8,389, 120,948. All-time sales and the month's total equal to the cent. (confirmed 1, 2026-12-26)
- The first 200 rows of To ship over six years, in two batches, are the plain query's in the same order; Filters by name, address and number and the list's search give the plain query's orders.
- Page, seconds: a month 3, a year 4.6, six years 8.4 to 8.7; the late counts after it 8 for a year and 27 for six (counted from the click). A picked To ship over six years opens in 27, 24 of them its own count: the part `orders-over-years-speed.md` names as staying slow.

## To ship in the menu and the older orders line (#21359)?
- Stood: the dashboard says 8,349 not shipped and "7,378 older orders are not shipped either", 15,727 together, as the plain count; the older ones are those placed over 30 days ago.
- The upgrade steps run again over this shop took 5 s.

## Profitability with thousands of return invoices (#21252)?
- Stood, December 2026: 11,031 orders, 353,505.00 without tax less 26,650.00 returned = 326,855.00; 27,170 units of 29,835 sold less 2,665 returned; goods 108,680.00; net 218,175.00. 4 s.

## What was mended?
- A form's fee: the return from the payment page opened a second time showed an error over a paid form; it shows the confirmation (#21447, PR #21458).
- The order profit job read every finished order again for each batch of 100: 2.1 s a batch near the end of a million, 40 orders a second. It reads on from its last order: 500 a second (#21477, PR #21430).

## What was seen and left?
- `pg_preorder_lines_out_sql()` (is an older pre-order out lately) reads a year's lines, 0.8 s at 1.7 M lines, on each request that asks for the pick waves' days. `order_items.preorder_date` has no index; one is a schema change.
- A seed without contacts makes MySQL read every order for the dashboard's latest orders (1.2 s); with 20,000 contacts it is 7 ms. Give a big seed its contacts before calling a query slow.

## What was not tried?
- A real payment account, card service, mail server or marketplace: PayPal and the card driver were pretend services, mails were written to files. The layouts' other providers (Stripe, iyzico and the rest) got no reply at all.
- A booking deposit's return opened twice (read in code only), a gift card service beside the account payment, erasure texts in German, French and Spanish.
- MySQL 8.4; two people paying at the same moment; the Orders list by ship or delivery dates on MySQL.
